<?php

namespace App\Modules\SocialAccounts\Queries;

use App\Modules\SocialAccounts\Actions\PrepareChannelForPublishing;
use App\Modules\SocialAccounts\Data\ChannelOptions;
use App\Modules\SocialAccounts\Data\PublishingChannel;
use App\Modules\SocialAccounts\Enums\ChannelOptionName;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * The choices a channel offers for one per-post option, for the composer and
 * for checking a post's settings when it is saved.
 *
 * The channel must be in the workspace and not removed, its platform
 * switched on, and the option one its platform offers (otherwise not found).
 * Static lists are answered without a token or a provider call. Lists read
 * from the provider need a channel that can publish (ACCOUNT_DISCONNECTED
 * otherwise); Pinterest boards and sections are then cached for ten minutes
 * per channel, option and params, and TikTok creator info is read fresh every
 * time. Sections are only listed for one of the channel's own boards.
 *
 * Provider calls are budgeted, because saving posts goes through here too:
 * each workspace makes at most LIVE_READS_PER_MINUTE of them, each TikTok
 * channel at most CREATOR_INFO_READS_PER_MINUTE (TikTok allows about 20), and
 * a cached list is fetched fresh for a missing value at most once per
 * REFETCH_SECONDS. Past a budget the read fails with RATE_LIMIT_EXCEEDED.
 * One instance remembers what it read, so a request (a batch included) asks
 * the provider once per channel, option and params.
 */
class ListChannelOptions
{
    public const CACHE_MINUTES = 10;

    public const LIVE_READS_PER_MINUTE = 120;

    public const CREATOR_INFO_READS_PER_MINUTE = 15;

    public const REFETCH_SECONDS = 60;

    /** @var array<string, ChannelOptions> what this instance already read from the provider or the cache */
    private array $remembered = [];

    public function __construct(
        private SocialPlatformRegistry $platforms,
        private PlatformAvailability $availability,
        private PrepareChannelForPublishing $prepareChannel,
    ) {}

    /** @param array<string, mixed> $params */
    public function execute(Workspace $workspace, string $channelId, string $name, array $params = []): ChannelOptions
    {
        return $this->read($workspace, $channelId, $name, $params, fresh: false)['options'];
    }

    /**
     * Whether the channel offers this value. A value missing from a cached
     * list is looked for once more in a fresh list, so a board made on
     * Pinterest in the last ten minutes is found.
     *
     * @param  array<string, mixed>  $params
     */
    public function offers(Workspace $workspace, string $channelId, string $name, array $params, string $value): bool
    {
        $listed = $this->read($workspace, $channelId, $name, $params, fresh: false);

        if ($listed['options']->offers($value) || ! $listed['cached'] || ! $this->mayRefetch($listed['key'])) {
            return $listed['options']->offers($value);
        }

        return $this->read($workspace, $channelId, $name, $params, fresh: true)['options']->offers($value);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{options: ChannelOptions, cached: bool, key: string}
     */
    private function read(Workspace $workspace, string $channelId, string $name, array $params, bool $fresh): array
    {
        $channel = Channel::query()
            ->where('workspace_id', $workspace->id)
            ->whereKey($channelId)
            ->with('official')
            ->firstOrFail();

        $this->availability->ensureEnabled($channel->platform);
        $option = $this->offeredOption($channel, $name);
        $params = $this->paramsFor($option, $params);
        $provider = $this->platforms->optionsProvider($channel->platform);

        $key = $this->cacheKey($channel, $option, $params);

        if ($option->isStatic()) {
            return ['options' => $provider->options($this->withoutToken($channel), $option->value, $params), 'cached' => false, 'key' => $key];
        }

        if (! $fresh && isset($this->remembered[$key])) {
            return ['options' => $this->remembered[$key], 'cached' => false, 'key' => $key];
        }

        if ($option === ChannelOptionName::Sections) {
            $this->ensureListedBoard($workspace, $channel->id, $params['board_id']);
        }

        $publishing = $this->prepareChannel->execute($workspace, $channel->id);
        $cached = $fresh || ! $option->isCached() ? null : Cache::get($key);

        if (is_array($cached)) {
            /** @var array{name: string, available: bool, reason: string|null, options: list<array{value: string, label: string}>} $cached */
            return ['options' => ChannelOptions::fromArray($cached), 'cached' => true, 'key' => $key];
        }

        $this->ensureWithinBudget($workspace, $channel, $option);
        $options = $provider->options($publishing, $option->value, $params);
        $this->remembered[$key] = $options;

        if ($option->isCached()) {
            Cache::put($key, $options->toArray(), now()->addMinutes(self::CACHE_MINUTES));
        }

        return ['options' => $options, 'cached' => false, 'key' => $key];
    }

    /** At most one fresh fetch per list and window, so unknown values cannot force a full re-read on every save. */
    private function mayRefetch(string $key): bool
    {
        return Cache::add("{$key}:refetched", true, now()->addSeconds(self::REFETCH_SECONDS));
    }

    private function ensureWithinBudget(Workspace $workspace, Channel $channel, ChannelOptionName $option): void
    {
        $this->spend("channel-options-live:{$workspace->id}", self::LIVE_READS_PER_MINUTE);

        if ($option === ChannelOptionName::CreatorInfo) {
            $this->spend("channel-options-creator:{$channel->id}", self::CREATOR_INFO_READS_PER_MINUTE);
        }
    }

    private function spend(string $key, int $perMinute): void
    {
        if (RateLimiter::tooManyAttempts($key, $perMinute)) {
            throw new TooManyRequestsHttpException(RateLimiter::availableIn($key), 'Too many option lookups with the social platform. Try again in a minute.');
        }

        RateLimiter::hit($key, 60);
    }

    private function offeredOption(Channel $channel, string $name): ChannelOptionName
    {
        $option = ChannelOptionName::tryFrom($name);

        if ($option === null || $option->platform() !== $channel->platform) {
            throw new NotFoundHttpException("This channel has no {$name} option.");
        }

        return $option;
    }

    /**
     * Only sections take a param: the board whose sections are listed.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, string>
     */
    private function paramsFor(ChannelOptionName $option, array $params): array
    {
        if ($option !== ChannelOptionName::Sections) {
            return [];
        }

        $boardId = $params['board_id'] ?? null;

        if (! is_string($boardId) || $boardId === '') {
            throw ValidationException::withMessages(['board_id' => ['Choose a board to list its sections.']]);
        }

        return ['board_id' => $boardId];
    }

    private function ensureListedBoard(Workspace $workspace, string $channelId, string $boardId): void
    {
        if (! $this->offers($workspace, $channelId, ChannelOptionName::Boards->value, [], $boardId)) {
            throw ValidationException::withMessages(['board_id' => ["Choose one of this Pinterest account's boards."]]);
        }
    }

    /** Static lists never read the token, so none is resolved for them. */
    private function withoutToken(Channel $channel): PublishingChannel
    {
        return new PublishingChannel($channel->id, $channel->platform, $channel->kind, $channel->official->external_id ?? '', $channel->name, $channel->handle, '');
    }

    /** @param array<string, string> $params */
    private function cacheKey(Channel $channel, ChannelOptionName $option, array $params): string
    {
        return "channel-options:{$channel->id}:{$option->value}:".md5((string) json_encode($params));
    }
}
