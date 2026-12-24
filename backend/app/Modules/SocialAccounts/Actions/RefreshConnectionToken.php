<?php

namespace App\Modules\SocialAccounts\Actions;

use App\Exceptions\DomainException;
use App\Modules\Billing\Queries\SubscriptionAccess;
use App\Modules\SocialAccounts\Events\ConnectionNeedsReconnect;
use App\Modules\SocialAccounts\Exceptions\AuthenticationExpired;
use App\Modules\SocialAccounts\Exceptions\PermanentPlatformFailure;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\Workspaces\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Refreshes a login's access token under a row lock.
 *
 * It requires the workspace owner's subscription or trial, skips the
 * provider call while the token is still fresh (for Instagram Login, which
 * renews its 60-day token with the token itself, until its last two weeks),
 * persists rotated tokens and
 * keeps the login active on temporary failures. A refresh the provider
 * rejects marks the login needs_reconnect and dispatches
 * ConnectionNeedsReconnect once the change is committed.
 */
class RefreshConnectionToken
{
    public function __construct(
        private SocialPlatformRegistry $platforms,
        private SubscriptionAccess $subscriptionAccess,
    ) {}

    /** @param int $refreshWithinMinutes Tokens valid for longer than this are left as they are. */
    public function execute(Workspace $workspace, string $connectionId, int $refreshWithinMinutes = 5): SocialConnection
    {
        $this->subscriptionAccess->ensureWorkspaceAccess($workspace);

        $authenticationExpired = null;
        $connection = DB::transaction(function () use ($workspace, $connectionId, $refreshWithinMinutes, &$authenticationExpired): SocialConnection {
            Workspace::query()
                ->whereKey($workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            $connection = SocialConnection::query()
                ->where('workspace_id', $workspace->id)
                ->whereKey($connectionId)
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensureConnectionCanRefresh($connection);
            if ($this->hasFreshAccessToken($connection, $this->refreshWindowMinutes($connection, $refreshWithinMinutes))) {
                return $connection;
            }

            try {
                $tokens = $this->platforms->refreshProvider($connection->provider->tokenPlatform(), $connection->provider)->refresh($connection->tokens());
                $connection->replaceTokens($tokens);

                $connection->save();
            } catch (AuthenticationExpired $exception) {
                $connection->requireReconnect();

                $connection->save();
                $authenticationExpired = $exception;
            }

            return $connection;
        });

        if ($authenticationExpired instanceof AuthenticationExpired) {
            ConnectionNeedsReconnect::dispatch($connection);

            throw $authenticationExpired;
        }

        return $connection;
    }

    private function ensureConnectionCanRefresh(SocialConnection $connection): void
    {
        if ($connection->provider->renewsWithAccessToken()) {
            return;
        }

        if (! $this->platforms->canRenewTokens($connection->provider)) {
            throw new PermanentPlatformFailure('This login does not use refreshable tokens. Reconnect it instead.');
        }

        if ($connection->tokens()->refreshToken() === null) {
            throw new DomainException('The login has no refresh token.', 'conflict_error', 'REFRESH_TOKEN_REQUIRED');
        }
    }

    private function refreshWindowMinutes(SocialConnection $connection, int $refreshWithinMinutes): int
    {
        return $connection->provider->renewsWithAccessToken()
            ? QueueTokenRefreshes::RENEW_WINDOW_DAYS * 24 * 60
            : $refreshWithinMinutes;
    }

    private function hasFreshAccessToken(SocialConnection $connection, int $refreshWithinMinutes): bool
    {
        return $connection->access_token_expires_at instanceof CarbonImmutable
            && $connection->access_token_expires_at->gt(now()->addMinutes($refreshWithinMinutes));
    }
}
