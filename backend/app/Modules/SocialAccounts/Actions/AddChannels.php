<?php

namespace App\Modules\SocialAccounts\Actions;

use App\Modules\Billing\Queries\SubscriptionAccess;
use App\Modules\SocialAccounts\Data\Destination;
use App\Modules\SocialAccounts\Enums\ChannelStatus;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Events\ChannelAdded;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\ChannelOfficial;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\SocialAccounts\Queries\PlatformAvailability;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds destinations a login can publish to as channels in its workspace.
 *
 * It lists the login's destinations again and accepts only ids from that
 * list that can be published to, so names, ids and tokens always come from
 * the provider, never the browser. An id that is already a channel is left
 * as it is; a removed channel with the same platform and id is restored
 * instead of added again. The login is locked again inside the transaction,
 * so a login removed since it was loaded adds and restores nothing (and no
 * token is written for it). Dispatches ChannelAdded once for each channel
 * created or restored.
 */
class AddChannels
{
    public function __construct(
        private SocialPlatformRegistry $platforms,
        private SubscriptionAccess $subscriptionAccess,
        private PlatformAvailability $availability,
        private CacheProfileImage $profileImages,
    ) {}

    /**
     * @param  list<string>  $externalIds
     * @return list<Channel> the channels for those ids, in the order asked for
     */
    public function execute(Workspace $workspace, string $connectionId, SocialPlatform $platform, array $externalIds): array
    {
        $this->subscriptionAccess->ensureCanReachPlatforms($workspace);
        $this->availability->ensureEnabled($platform);

        $connection = SocialConnection::query()
            ->where('workspace_id', $workspace->id)
            ->whereKey($connectionId)
            ->firstOrFail();

        $listed = collect($this->platforms->destinationsProvider($platform, $connection->provider)->destinations($connection->credentials()))
            ->filter(fn (Destination $destination): bool => $destination->platform === $platform)
            ->keyBy(fn (Destination $destination): string => $destination->externalId);

        return $this->save($connection, $this->chosen($listed, $externalIds), refreshExisting: false);
    }

    /**
     * Creates or restores a channel for each destination. With refreshExisting,
     * a channel that already exists takes the provider's latest details and
     * token (an OAuth reconnect); otherwise it is left untouched.
     *
     * @param  list<Destination>  $destinations
     * @return list<Channel>
     */
    public function save(SocialConnection $connection, array $destinations, bool $refreshExisting): array
    {
        $destinations = array_map(fn (Destination $destination): Destination => $this->profileImages->destination($connection->workspace_id, $destination), $destinations);

        return DB::transaction(function () use ($connection, $destinations, $refreshExisting): array {
            Workspace::query()
                ->whereKey($connection->workspace_id)
                ->lockForUpdate()
                ->firstOrFail();

            SocialConnection::query()
                ->whereKey($connection->id)
                ->lockForUpdate()
                ->firstOrFail();

            return array_map(
                fn (Destination $destination): Channel => $this->saveDestination($connection, $destination, $refreshExisting),
                $destinations,
            );
        });
    }

    private function saveDestination(SocialConnection $connection, Destination $destination, bool $refreshExisting): Channel
    {
        $official = ChannelOfficial::query()
            ->where('workspace_id', $connection->workspace_id)
            ->where('platform', $destination->platform)
            ->where('external_id', $destination->externalId)
            ->lockForUpdate()
            ->first();

        if ($official === null) {
            return $this->create($connection, $destination);
        }

        $channel = Channel::withTrashed()
            ->whereKey($official->channel_id)
            ->lockForUpdate()
            ->firstOrFail();

        if (! $channel->trashed() && ! $refreshExisting) {
            return $channel;
        }

        $wasRemoved = $channel->trashed();

        $channel->fill($this->channelAttributes($destination));
        $channel->deleted_at = null;
        $official->fill($this->officialAttributes($connection, $destination));

        $channel->save();
        $official->save();

        if ($wasRemoved) {
            ChannelAdded::dispatch($channel);
        }

        return $channel;
    }

    private function create(SocialConnection $connection, Destination $destination): Channel
    {
        $channel = Channel::query()->create([
            'workspace_id' => $connection->workspace_id,
            'platform' => $destination->platform,
            'kind' => $destination->kind,
            ...$this->channelAttributes($destination),
        ]);

        ChannelOfficial::query()->create([
            'channel_id' => $channel->id,
            'workspace_id' => $connection->workspace_id,
            'platform' => $destination->platform,
            'external_id' => $destination->externalId,
            ...$this->officialAttributes($connection, $destination),
        ]);

        ChannelAdded::dispatch($channel);

        return $channel;
    }

    /** @return array<string, mixed> */
    private function channelAttributes(Destination $destination): array
    {
        return [
            'name' => $destination->name,
            'handle' => $destination->handle,
            'avatar_url' => $destination->avatarUrl,
            'status' => ChannelStatus::Active,
            'last_synced_at' => now(),
        ];
    }

    /** @return array<string, mixed> */
    private function officialAttributes(SocialConnection $connection, Destination $destination): array
    {
        return [
            'connection_id' => $connection->id,
            'access_token' => $destination->accessToken(),
            'token_expires_at' => null,
        ];
    }

    /**
     * @param  Collection<string, Destination>  $listed
     * @param  list<string>  $externalIds
     * @return list<Destination>
     */
    private function chosen(Collection $listed, array $externalIds): array
    {
        $errors = [];

        foreach ($externalIds as $index => $externalId) {
            $destination = $listed->get($externalId);

            if ($destination === null) {
                $errors["external_ids.{$index}"] = ['This login cannot reach that destination. Reconnect it and try again.'];
            } elseif (! $destination->canPublish) {
                $errors["external_ids.{$index}"] = [$destination->reason ?? 'PayToSocial cannot publish there.'];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return array_map(fn (string $externalId): Destination => $listed->get($externalId), $externalIds);
    }
}
