<?php

namespace App\Modules\SocialAccounts\Actions;

use App\Exceptions\DomainException;
use App\Modules\SocialAccounts\Data\PublishingChannel;
use App\Modules\SocialAccounts\Enums\ChannelStatus;
use App\Modules\SocialAccounts\Exceptions\AuthenticationExpired;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\ChannelOfficial;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\Workspaces\Models\Workspace;
use Carbon\CarbonImmutable;

/**
 * Resolves the channel and token a publish uses: the channel's own token
 * when it has one, otherwise its login's, refreshed first when it expires
 * within five minutes. This is Publishing's only way to a token.
 *
 * An unusable channel is refused with a conflict, checked in this order: a
 * removed channel, or one without a login (removed logins included), with
 * ACCOUNT_DISCONNECTED; a channel PayToSocial lost access to with
 * CHANNEL_LOST_ACCESS; a channel or login that needs reconnecting with
 * CHANNEL_NEEDS_RECONNECT. A login token that is about to expire and cannot
 * be refreshed is refused as expired.
 */
class PrepareChannelForPublishing
{
    private const REFRESH_MARGIN_MINUTES = 5;

    public function __construct(
        private SocialPlatformRegistry $platforms,
        private RefreshConnectionToken $refreshToken,
    ) {}

    public function execute(Workspace $workspace, string $channelId): PublishingChannel
    {
        $channel = Channel::withTrashed()
            ->where('workspace_id', $workspace->id)
            ->whereKey($channelId)
            ->with('official.socialConnection')
            ->firstOrFail();

        $official = $channel->official;
        $connection = $official?->socialConnection;

        if (! $this->isConnected($channel, $official, $connection)) {
            throw new DomainException('The channel must be reconnected before publishing.', 'conflict_error', 'ACCOUNT_DISCONNECTED');
        }

        if ($channel->status === ChannelStatus::LostAccess) {
            throw new DomainException(
                "PayToSocial no longer has access to {$channel->name}. Check its permissions on {$this->platforms->get($channel->platform)->name}, then reconnect it.",
                'conflict_error',
                'CHANNEL_LOST_ACCESS',
            );
        }

        if ($this->needsReconnect($channel, $connection)) {
            throw new DomainException("{$channel->name} needs reconnecting. Reconnect it on the Accounts page, then retry the post.", 'conflict_error', 'CHANNEL_NEEDS_RECONNECT');
        }

        if ($official->hasOwnToken()) {
            return self::publishingChannel($channel, $official, (string) $official->access_token, true);
        }

        if ($this->tokenExpiresSoon($connection)) {
            $this->ensureTokenCanBeRefreshed($connection);

            $connection = $this->refreshToken->execute($workspace, $connection->id);
        }

        return self::publishingChannel($channel, $official, $connection->tokens()->accessToken(), false);
    }

    public static function publishingChannel(Channel $channel, ChannelOfficial $official, string $token, bool $ownToken): PublishingChannel
    {
        return new PublishingChannel(
            id: $channel->id,
            platform: $channel->platform,
            kind: $channel->kind,
            externalId: $official->external_id,
            name: $channel->name,
            handle: $channel->handle,
            accessToken: $token,
            hasOwnToken: $ownToken,
            route: $official->socialConnection?->provider,
        );
    }

    /**
     * @phpstan-assert-if-true ChannelOfficial $official
     * @phpstan-assert-if-true SocialConnection $connection
     */
    private function isConnected(Channel $channel, ?ChannelOfficial $official, ?SocialConnection $connection): bool
    {
        return ! $channel->trashed()
            && $official !== null
            && $connection !== null
            && $connection->hasAccessToken();
    }

    private function needsReconnect(Channel $channel, SocialConnection $connection): bool
    {
        return $channel->status !== ChannelStatus::Active || ! $connection->isActive();
    }

    private function tokenExpiresSoon(SocialConnection $connection): bool
    {
        return $connection->access_token_expires_at instanceof CarbonImmutable
            && $connection->access_token_expires_at->lte(now()->addMinutes(self::REFRESH_MARGIN_MINUTES));
    }

    private function ensureTokenCanBeRefreshed(SocialConnection $connection): void
    {
        if (! $connection->canRenewToken($this->platforms)) {
            throw new AuthenticationExpired;
        }
    }
}
