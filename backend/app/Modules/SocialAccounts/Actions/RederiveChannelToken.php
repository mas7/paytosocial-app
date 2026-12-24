<?php

namespace App\Modules\SocialAccounts\Actions;

use App\Modules\SocialAccounts\Data\Destination;
use App\Modules\SocialAccounts\Data\PublishingChannel;
use App\Modules\SocialAccounts\Exceptions\AuthenticationExpired;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\ChannelOfficial;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Facades\DB;

/**
 * Fetches a channel's own token again from its login, after the platform
 * rejected the stored one (a Facebook Page token, read from the Pages the
 * login token reaches), and saves it on channel_official. Fails as expired
 * authentication when the login no longer reaches the channel or gets no
 * token for it. The provider is called before any lock; the write then locks
 * the workspace, the channel and its login (the order RemoveConnection
 * uses) and is refused, also as expired authentication, when the channel or
 * login was removed meanwhile or the channel moved to another login, so a
 * removed login's channels never get a token back. Returns the channel ready
 * to publish with the new token.
 */
class RederiveChannelToken
{
    public function __construct(private SocialPlatformRegistry $platforms) {}

    public function execute(Workspace $workspace, string $channelId): PublishingChannel
    {
        $channel = Channel::query()
            ->where('workspace_id', $workspace->id)
            ->whereKey($channelId)
            ->with('official.socialConnection')
            ->firstOrFail();

        $official = $channel->official ?? throw new AuthenticationExpired;
        $connection = $official->socialConnection ?? throw new AuthenticationExpired;

        $token = $this->tokenFor($official, $this->platforms->destinationsProvider($channel->platform, $connection->provider)->destinations($connection->credentials()));

        DB::transaction(function () use ($workspace, $channel, $official, $token): void {
            Workspace::query()
                ->whereKey($workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedChannel = Channel::query()
                ->where('workspace_id', $workspace->id)
                ->whereKey($channel->id)
                ->lockForUpdate()
                ->first();
            $locked = ChannelOfficial::query()
                ->whereKey($official->channel_id)
                ->lockForUpdate()
                ->first();
            $lockedLogin = $locked === null ? null : SocialConnection::query()
                ->whereKey($locked->connection_id)
                ->lockForUpdate()
                ->first();

            if (! $this->isStillReachedThrough($lockedChannel, $locked, $lockedLogin, $official)) {
                throw new AuthenticationExpired;
            }

            $locked->access_token = $token;

            $locked->save();
        });

        return PrepareChannelForPublishing::publishingChannel($channel, $official, $token, true);
    }

    /** @phpstan-assert-if-true ChannelOfficial $locked */
    private function isStillReachedThrough(?Channel $channel, ?ChannelOfficial $locked, ?SocialConnection $login, ChannelOfficial $listedWith): bool
    {
        return $channel !== null
            && $locked !== null
            && $login !== null
            && $locked->connection_id === $listedWith->connection_id;
    }

    /** @param list<Destination> $destinations */
    private function tokenFor(ChannelOfficial $official, array $destinations): string
    {
        foreach ($destinations as $destination) {
            if ($destination->platform === $official->platform && $destination->externalId === $official->external_id && $destination->accessToken() !== null) {
                return $destination->accessToken();
            }
        }

        throw new AuthenticationExpired;
    }
}
