<?php

namespace App\Modules\Publishing\Actions;

use App\Modules\Publishing\Data\TargetSettingsRules;
use App\Modules\Publishing\Models\Post;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Queries\CheckChannelOptions;
use App\Modules\SocialAccounts\Queries\PlatformAvailability;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Sets the channels a post publishes to, replacing any previous targets.
 *
 * Channels must belong to the post's workspace and not be removed (others
 * are reported as not found), and their platform must be switched on and
 * support publishing. Each target's settings are validated for its
 * platform. Callers run check() before their transaction, because checking
 * settings against a channel's options can call the provider; execute()
 * repeats the shape checks and writes inside the caller's transaction.
 */
class ReplacePostTargets
{
    public function __construct(
        private SocialPlatformRegistry $platforms,
        private PlatformAvailability $availability,
        private CheckChannelOptions $channelOptions,
    ) {}

    /**
     * Checks every target's channel and settings shape first. Only when all
     * of them pass are the settings checked against the choices each channel
     * offers, so a request with a shape error makes no provider call.
     *
     * @param  list<array{channel_id: string, platform_settings?: array<string, mixed>}>  $targets
     */
    public function check(Workspace $workspace, array $targets): void
    {
        $this->ensureValidShape($workspace->id, $targets);

        $errors = [];

        foreach ($targets as $index => $target) {
            foreach ($this->channelOptions->execute($workspace, $target['channel_id'], $target['platform_settings'] ?? []) as $key => $messages) {
                $errors["targets.{$index}.platform_settings.{$key}"] = $messages;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** @param list<array{channel_id: string, platform_settings?: array<string, mixed>}> $targets */
    public function execute(Post $post, array $targets): void
    {
        $channels = $this->ensureValidShape($post->workspace_id, $targets);

        $post->targets()->delete();

        foreach ($targets as $target) {
            $channel = $channels->get($target['channel_id']);

            $post->targets()->create([
                'workspace_id' => $post->workspace_id,
                'channel_id' => $channel->id,
                'platform' => $channel->platform,
                'status' => 'pending',
                'platform_settings' => $target['platform_settings'] ?? [],
            ]);
        }
    }

    /**
     * @param  list<array{channel_id: string, platform_settings?: array<string, mixed>}>  $targets
     * @return Collection<string, Channel>
     */
    private function ensureValidShape(string $workspaceId, array $targets): Collection
    {
        $channels = $this->workspaceChannels($workspaceId, array_column($targets, 'channel_id'));

        $errors = [];

        foreach ($targets as $index => $target) {
            $errors += $this->targetErrors($index, $channels->get($target['channel_id']), $target['platform_settings'] ?? []);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $channels;
    }

    /**
     * @param  list<string>  $channelIds
     * @return Collection<string, Channel>
     */
    private function workspaceChannels(string $workspaceId, array $channelIds): Collection
    {
        $channels = Channel::query()
            ->where('workspace_id', $workspaceId)
            ->whereIn('id', $channelIds)
            ->get()
            ->keyBy('id');

        if ($channels->count() !== count(array_unique($channelIds))) {
            throw (new ModelNotFoundException)->setModel(Channel::class, $channelIds);
        }

        return $channels;
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, list<string>>
     */
    private function targetErrors(int $index, Channel $channel, array $settings): array
    {
        if (! $this->availability->isEnabled($channel->platform)) {
            return ["targets.{$index}.channel_id" => [$this->availability->unavailableMessage($channel->platform)]];
        }

        if (! $this->platforms->get($channel->platform)->supportsPublishing) {
            return ["targets.{$index}.channel_id" => ["Publishing to {$channel->platform->value} is not available yet."]];
        }

        $rules = TargetSettingsRules::for($channel->platform);
        $errors = [];

        foreach (array_diff(array_keys($settings), array_keys($rules)) as $unknown) {
            $errors["targets.{$index}.platform_settings.{$unknown}"] = ["This setting is not supported for {$channel->platform->value}."];
        }

        foreach (Validator::make($settings, $rules)->errors()->messages() as $key => $messages) {
            $errors["targets.{$index}.platform_settings.{$key}"] = $messages;
        }

        return $errors;
    }
}
