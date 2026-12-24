<?php

namespace App\Modules\SocialAccounts\Actions;

use App\Modules\SocialAccounts\Data\PlatformCapabilities;
use App\Modules\SocialAccounts\Enums\ConnectionProvider;
use App\Modules\SocialAccounts\Enums\ConnectionStatus;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Jobs\RefreshConnectionTokenJob;
use App\Modules\SocialAccounts\Models\SocialConnection;
use Illuminate\Database\Eloquent\Builder;

/**
 * Queues a token refresh for every active login whose access token expires
 * within the refresh window and that can still be refreshed: with a refresh
 * token that has not expired, or, for Instagram Login, with an access token
 * in its last two weeks that has not expired yet. Jobs carry only the
 * connection ID. Returns the number of jobs queued.
 */
class QueueTokenRefreshes
{
    /** Covers the 15-minute schedule plus the 5-minute margin publishing needs. */
    public const REFRESH_WINDOW_MINUTES = 30;

    /** Instagram Login tokens last 60 days; two weeks gives the renewal time to retry before the 7-day warning. */
    public const RENEW_WINDOW_DAYS = 14;

    public function __construct(private SocialPlatformRegistry $platforms) {}

    public function execute(): int
    {
        $connectionIds = SocialConnection::query()
            ->where('status', ConnectionStatus::Active)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $refreshTokenLogins) => $this->withExpiringRefreshableToken($refreshTokenLogins))
                ->orWhere(fn (Builder $selfRenewingLogins) => $this->withTokenToRenew($selfRenewingLogins)))
            ->pluck('id');

        $connectionIds->each(fn (string $connectionId) => RefreshConnectionTokenJob::dispatch($connectionId));

        return $connectionIds->count();
    }

    /** @param Builder<SocialConnection> $query */
    private function withExpiringRefreshableToken(Builder $query): void
    {
        $query->whereIn('provider', $this->refreshableProviders())
            ->whereNotNull('refresh_token')
            ->where('access_token_expires_at', '<=', now()->addMinutes(self::REFRESH_WINDOW_MINUTES))
            ->where(fn (Builder $refreshToken) => $refreshToken
                ->whereNull('refresh_token_expires_at')
                ->orWhere('refresh_token_expires_at', '>', now()));
    }

    /**
     * Instagram Login renews a token that is still valid, so an expired one is left for a reconnect.
     *
     * @param  Builder<SocialConnection>  $query
     */
    private function withTokenToRenew(Builder $query): void
    {
        $query->where('provider', ConnectionProvider::InstagramLogin)
            ->where('access_token_expires_at', '<=', now()->addDays(self::RENEW_WINDOW_DAYS))
            ->where('access_token_expires_at', '>', now());
    }

    /** @return list<string> */
    private function refreshableProviders(): array
    {
        $refreshable = collect($this->platforms->all())
            ->filter(fn (PlatformCapabilities $platform): bool => $platform->supportsTokenRefresh)
            ->map(fn (PlatformCapabilities $platform) => $platform->platform)
            ->all();

        return collect(ConnectionProvider::cases())
            ->filter(fn (ConnectionProvider $provider): bool => in_array($provider->tokenPlatform(), $refreshable, true))
            ->map(fn (ConnectionProvider $provider): string => $provider->value)
            ->values()
            ->all();
    }
}
