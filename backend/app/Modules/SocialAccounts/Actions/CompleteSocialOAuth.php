<?php

namespace App\Modules\SocialAccounts\Actions;

use App\Exceptions\DomainException;
use App\Modules\Billing\Queries\SubscriptionAccess;
use App\Modules\SocialAccounts\Data\ConnectedLogin;
use App\Modules\SocialAccounts\Data\ConnectResult;
use App\Modules\SocialAccounts\Data\Destination;
use App\Modules\SocialAccounts\Data\DestinationListing;
use App\Modules\SocialAccounts\Enums\ConnectionProvider;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Exceptions\InvalidPlatformPayload;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\SocialAccounts\Models\SocialOAuthAttempt;
use App\Modules\SocialAccounts\Queries\PlatformAvailability;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Facades\DB;

/**
 * Completes an OAuth callback: saves the login and, where the login reaches
 * exactly one destination, adds that channel.
 *
 * It consumes callback state once, and only for the browser that started the
 * attempt (OAuthBrowserCookie), re-checks the workspace owner's access
 * (the callback arrives outside the workspace middleware), exchanges the
 * authorization code, and creates or updates the workspace's connection for
 * that provider and remote user (new tokens, the union of granted scopes,
 * active again). A removed login of the same remote user is restored, with
 * only the scopes just granted; its channels come back when picked again. The attempt's login route decides which provider finishes
 * it (Instagram Login or Facebook Login for Instagram). Facebook Login and
 * LinkedIn logins add nothing: the person picks destinations next. Other
 * logins list their destinations and add the one channel, unless it cannot
 * be published to; a channel already added through another login moves to
 * this one. A login that already has channels is re-synced on each of their
 * platforms (SyncConnectionChannels), reusing the one listing a
 * single-destination login already made.
 *
 * A Reconnect (the attempt names a login) never goes to the pick screen.
 * When the same person signs in, that login is updated and re-synced as
 * above. When someone else does, their login is saved as its own connection
 * by the same rules and the original is left exactly as it was; the result
 * says so, so the person is told the original still needs reconnecting.
 */
class CompleteSocialOAuth
{
    public function __construct(
        private SocialPlatformRegistry $platforms,
        private SubscriptionAccess $subscriptionAccess,
        private PlatformAvailability $availability,
        private AddChannels $addChannels,
        private SyncConnectionChannels $sync,
        private CacheProfileImage $profileImages,
    ) {}

    public function execute(
        SocialPlatform $platform,
        string $state,
        ?string $browserToken,
        string $code,
        ?string $expectedWorkspaceId = null,
    ): ConnectResult {
        if (! $this->hasValidCallbackInput($state, $code)) {
            throw $this->invalidState();
        }

        $attempt = $this->consume($platform, $state, $browserToken, $expectedWorkspaceId);

        $this->subscriptionAccess->ensureCanReachPlatforms($attempt->workspace);
        $this->availability->ensureEnabled($platform);

        $login = $this->platforms->oauthProvider($platform, $attempt->provider)->exchangeCode($code, $attempt);
        if (! $this->isValidLogin($attempt, $login)) {
            throw new InvalidPlatformPayload;
        }

        $reconnecting = $this->connectionToReconnect($attempt);
        $reconnect = $reconnecting === null ? null : $this->reconnectOutcome($reconnecting, $login);

        $connection = $this->saveConnection($attempt, $login);
        $listings = $connection->provider->offersPick() ? [] : [$platform->value => $this->sync->listing($connection, $platform)];

        $this->sync->execute($connection, $this->sync->platformsWithChannels($connection), $listings);

        $destination = isset($listings[$platform->value]) ? $this->singleDestination($listings[$platform->value]) : null;
        $channels = $destination === null ? [] : $this->addChannels->save($connection, [$destination], refreshExisting: true);
        $next = $destination === null && $reconnect === null ? ConnectResult::NEXT_PICK : ConnectResult::NEXT_DONE;

        return new ConnectResult($connection, $platform, $channels, $next, $reconnect, $reconnecting?->id);
    }

    public function consume(
        SocialPlatform $platform,
        string $state,
        ?string $browserToken,
        ?string $expectedWorkspaceId = null,
    ): SocialOAuthAttempt {
        if (! $this->hasValidStateFormat($state)) {
            throw $this->invalidState();
        }

        return DB::transaction(function () use ($platform, $state, $browserToken, $expectedWorkspaceId): SocialOAuthAttempt {
            $attempt = SocialOAuthAttempt::query()
                ->where('state_hash', hash('sha256', $state))
                ->lockForUpdate()
                ->first();

            if (! $this->canConsumeAttempt($attempt, $platform, $browserToken, $expectedWorkspaceId)) {
                throw $this->invalidState();
            }

            $attempt->update(['consumed_at' => now()]);

            return $attempt;
        });
    }

    /** The login a Reconnect was started for, unless it has been removed since. */
    private function connectionToReconnect(SocialOAuthAttempt $attempt): ?SocialConnection
    {
        if ($attempt->reconnect_connection_id === null) {
            return null;
        }

        return SocialConnection::query()
            ->where('workspace_id', $attempt->workspace_id)
            ->whereKey($attempt->reconnect_connection_id)
            ->first();
    }

    private function reconnectOutcome(SocialConnection $reconnecting, ConnectedLogin $login): string
    {
        $samePerson = $reconnecting->provider === $login->provider && $reconnecting->remote_user_id === $login->remoteUserId;

        return $samePerson ? ConnectResult::RECONNECT_SAME : ConnectResult::RECONNECT_DIFFERENT;
    }

    private function hasValidCallbackInput(string $state, string $code): bool
    {
        return $this->hasValidStateFormat($state) && trim($code) !== '';
    }

    private function hasValidStateFormat(string $state): bool
    {
        return preg_match('/^[a-f0-9]{64}$/D', $state) === 1;
    }

    private function saveConnection(SocialOAuthAttempt $attempt, ConnectedLogin $login): SocialConnection
    {
        $avatar = $this->profileImages->execute($attempt->workspace_id, 'login:'.$login->provider->value.':'.$login->remoteUserId, $login->avatarUrl);

        return DB::transaction(function () use ($attempt, $login, $avatar): SocialConnection {
            Workspace::query()
                ->whereKey($attempt->workspace_id)
                ->lockForUpdate()
                ->firstOrFail();

            $connection = SocialConnection::withTrashed()
                ->where('workspace_id', $attempt->workspace_id)
                ->where('provider', $login->provider)
                ->where('remote_user_id', $login->remoteUserId)
                ->lockForUpdate()
                ->first() ?? new SocialConnection([
                    'workspace_id' => $attempt->workspace_id,
                    'provider' => $login->provider,
                    'remote_user_id' => $login->remoteUserId,
                    'scopes' => [],
                ]);

            $keptScopes = $connection->trashed() ? [] : $connection->scopes;

            $connection->fill([
                'connected_by_user_id' => $attempt->user_id,
                'name' => $login->name,
                'avatar_url' => $avatar,
                'scopes' => array_values(array_unique([...$keptScopes, ...$login->scopes])),
            ]);
            $connection->replaceTokens($login->tokens());
            $connection->deleted_at = null;

            $connection->save();

            return $connection;
        });
    }

    /** The login's one destination on the platform, or null when there is none that can be published to. */
    private function singleDestination(DestinationListing $listing): ?Destination
    {
        $destinations = $listing->destinations;

        return count($destinations) === 1 && $destinations[0]->canPublish ? $destinations[0] : null;
    }

    private function isValidLogin(SocialOAuthAttempt $attempt, ConnectedLogin $login): bool
    {
        return $login->provider === ConnectionProvider::forPlatform($attempt->platform, $attempt->provider)
            && trim($login->remoteUserId) !== ''
            && trim($login->name) !== ''
            && $login->tokens()->accessToken() !== '';
    }

    private function canConsumeAttempt(
        ?SocialOAuthAttempt $attempt,
        SocialPlatform $platform,
        ?string $browserToken,
        ?string $expectedWorkspaceId,
    ): bool {
        return $attempt instanceof SocialOAuthAttempt
            && $attempt->platform === $platform
            && $this->startedInBrowser($attempt, $browserToken)
            && $attempt->consumed_at === null
            && $attempt->expires_at->gt(now())
            && ($expectedWorkspaceId === null || $attempt->workspace_id === $expectedWorkspaceId);
    }

    private function startedInBrowser(SocialOAuthAttempt $attempt, ?string $browserToken): bool
    {
        return $browserToken !== null && $attempt->browser_hash !== null
            && hash_equals($attempt->browser_hash, hash('sha256', $browserToken));
    }

    private function invalidState(): DomainException
    {
        return new DomainException(
            'The OAuth authorization is invalid, expired, or has already been used.',
            'authentication_error',
            'OAUTH_STATE_INVALID',
            401,
        );
    }
}
