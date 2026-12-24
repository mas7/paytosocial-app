<?php

namespace App\Modules\SocialAccounts\Actions;

use App\Exceptions\DomainException;
use App\Modules\Billing\Queries\SubscriptionAccess;
use App\Modules\SocialAccounts\Contracts\ListsPartialDestinations;
use App\Modules\SocialAccounts\Data\Destination;
use App\Modules\SocialAccounts\Data\DestinationListing;
use App\Modules\SocialAccounts\Enums\ChannelStatus;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Exceptions\RateLimited;
use App\Modules\SocialAccounts\Exceptions\TemporaryPlatformFailure;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\SocialAccounts\Queries\ListDestinations;
use App\Modules\SocialAccounts\Queries\PlatformAvailability;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Re-syncs a login's channels with what the provider lists now.
 *
 * For each platform it lists the login's destinations (before any lock),
 * then, in one transaction that locks the workspace, compares them with the
 * login's channels on that platform that are not removed. A listed channel
 * takes the provider's name, handle, avatar and per-destination token and
 * becomes active (even when it cannot be published to); a missing one
 * becomes lost_access and is never deleted. Nothing is added, channels of
 * other logins and removed channels are never touched, and a listing the
 * integration knows is incomplete marks nothing lost_access. A switched-off
 * platform is skipped, and so is a workspace that cannot reach platforms
 * (no subscription or trial): the pick screen still shows its listing but
 * nothing is written. In execute() a provider error leaves that platform as
 * it was: temporary failures are reported, none are thrown. No events are
 * dispatched.
 */
class SyncConnectionChannels
{
    public function __construct(
        private SocialPlatformRegistry $platforms,
        private PlatformAvailability $availability,
        private ListDestinations $listDestinations,
        private SubscriptionAccess $subscriptionAccess,
        private CacheProfileImage $profileImages,
    ) {}

    /**
     * @param  list<SocialPlatform>  $platforms
     * @param  array<string, DestinationListing>  $listings  listings already fetched in this request, by platform
     */
    public function execute(SocialConnection $connection, array $platforms, array $listings = []): void
    {
        if (! $this->workspaceCanSync($connection)) {
            return;
        }

        foreach ($platforms as $platform) {
            if (! $this->availability->isEnabled($platform)) {
                continue;
            }

            try {
                $listing = $listings[$platform->value] ?? $this->listing($connection, $platform);
            } catch (Throwable $exception) {
                $this->reportIfUnexpected($exception);

                continue;
            }

            $this->apply($connection, $platform, $listing);
        }
    }

    /**
     * The pick screen: lists the login's destinations on one platform once,
     * syncs its channels there from that listing, and returns the listing
     * with the channel each destination is. Provider errors are thrown.
     *
     * @return list<array{external_id: string, platform: string, kind: string, name: string, handle: string|null, avatar_url: string|null, can_publish: bool, reason: string|null, channel_id: string|null}>
     */
    public function forPickScreen(SocialConnection $connection, SocialPlatform $platform): array
    {
        $this->availability->ensureEnabled($platform);

        $listing = $this->listing($connection, $platform);

        if ($this->workspaceCanSync($connection)) {
            $this->apply($connection, $platform, $listing);
        }

        return $this->listDestinations->execute($connection, $platform, $listing->destinations);
    }

    /** One provider listing of the login's destinations on a platform. */
    public function listing(SocialConnection $connection, SocialPlatform $platform): DestinationListing
    {
        $provider = $this->platforms->destinationsProvider($platform, $connection->provider);
        $credentials = $connection->credentials();

        $listing = $provider instanceof ListsPartialDestinations
            ? $provider->destinationListing($credentials)
            : new DestinationListing($provider->destinations($credentials));

        return $listing->forPlatform($platform);
    }

    /** @return list<SocialPlatform> the platforms on which the login has channels that are not removed */
    public function platformsWithChannels(SocialConnection $connection): array
    {
        return Channel::query()
            ->where('workspace_id', $connection->workspace_id)
            ->whereHas('official', fn ($official) => $official->where('connection_id', $connection->id))
            ->distinct()
            ->orderBy('platform')
            ->pluck('platform')
            ->values()
            ->all();
    }

    /** A lapsed workspace can clean up but cannot sync, as it cannot add or refresh. */
    private function workspaceCanSync(SocialConnection $connection): bool
    {
        $workspace = Workspace::query()->findOrFail($connection->workspace_id);

        return $this->subscriptionAccess->blockedReason($workspace) === null;
    }

    private function apply(SocialConnection $connection, SocialPlatform $platform, DestinationListing $listing): void
    {
        $existing = Channel::query()
            ->where('workspace_id', $connection->workspace_id)
            ->where('platform', $platform)
            ->whereHas('official', fn ($official) => $official->where('connection_id', $connection->id))
            ->with('official')
            ->get()->pluck('official.external_id')->all();

        $listed = collect($listing->destinations)
            ->map(fn (Destination $destination): Destination => in_array($destination->externalId, $existing, true)
                ? $this->profileImages->destination($connection->workspace_id, $destination) : $destination)
            ->keyBy(fn (Destination $destination): string => $destination->externalId);

        DB::transaction(function () use ($connection, $platform, $listing, $listed): void {
            Workspace::query()
                ->whereKey($connection->workspace_id)
                ->lockForUpdate()
                ->firstOrFail();

            $channels = Channel::query()
                ->where('workspace_id', $connection->workspace_id)
                ->where('platform', $platform)
                ->whereHas('official', fn ($official) => $official->where('connection_id', $connection->id))
                ->with('official')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($channels as $channel) {
                $this->syncChannel($channel, $listed, $listing->complete);
            }
        });
    }

    /** @param Collection<string, Destination> $listed */
    private function syncChannel(Channel $channel, Collection $listed, bool $listingIsComplete): void
    {
        $official = $channel->official;
        $destination = $official === null ? null : $listed->get($official->external_id);

        if ($official !== null && $destination !== null) {
            $channel->fill([
                'name' => $destination->name,
                'handle' => $destination->handle,
                'avatar_url' => $destination->avatarUrl,
                'status' => ChannelStatus::Active,
                'last_synced_at' => now(),
            ]);
            $official->fill(['access_token' => $destination->accessToken(), 'token_expires_at' => null]);

            $channel->save();
            $official->save();

            return;
        }

        if ($listingIsComplete) {
            $channel->status = ChannelStatus::LostAccess;

            $channel->save();
        }
    }

    /** Rate limits, provider outages and bugs are worth a look; an expired or refused login is not. */
    private function reportIfUnexpected(Throwable $exception): void
    {
        if ($exception instanceof TemporaryPlatformFailure || $exception instanceof RateLimited || ! $exception instanceof DomainException) {
            report($exception);
        }
    }
}
