<?php

namespace App\Modules\SocialAccounts\Actions;

use App\Modules\Billing\Queries\SubscriptionAccess;
use App\Modules\Identity\Models\User;
use App\Modules\SocialAccounts\Enums\ConnectionProvider;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Exceptions\PermanentPlatformFailure;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Models\SocialOAuthAttempt;
use App\Modules\SocialAccounts\Queries\PlatformAvailability;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Starts an OAuth authorization attempt for a workspace social account.
 *
 * It requires the workspace owner's subscription or verified trial, validates
 * the return path, creates short-lived state and PKCE values, persists the
 * attempt with its login route (null for the platform's default) and the
 * login it reconnects (null for a plain connect; the Form Request checks it
 * belongs to the workspace and route), and returns the authorization data
 * from that route's provider.
 */
class BeginSocialOAuth
{
    public function __construct(
        private SocialPlatformRegistry $platforms,
        private SubscriptionAccess $subscriptionAccess,
        private PlatformAvailability $availability,
    ) {}

    /**
     * @return array{authorization_url: string, state: string, expires_in: int, platform: string}
     */
    public function execute(
        User $actor,
        Workspace $workspace,
        SocialPlatform $platform,
        string $browserToken,
        string $returnUrl = '/dashboard/accounts',
        ?ConnectionProvider $route = null,
        ?string $reconnectConnectionId = null,
    ): array {
        $this->ensureSafeReturnUrl($returnUrl);
        $this->ensurePlatformSupportsOAuth($platform);
        $this->availability->ensureEnabled($platform);
        $this->subscriptionAccess->ensureCanReachPlatforms($workspace);

        $provider = $this->platforms->oauthProvider($platform, $route);
        $state = bin2hex(random_bytes(32));
        $pkceVerifier = $this->pkceVerifier();

        $attempt = DB::transaction(function () use ($actor, $workspace, $platform, $route, $reconnectConnectionId, $browserToken, $state, $pkceVerifier, $returnUrl): SocialOAuthAttempt {
            return SocialOAuthAttempt::create([
                'workspace_id' => $workspace->id,
                'user_id' => $actor->id,
                'platform' => $platform,
                'provider' => $route,
                'reconnect_connection_id' => $reconnectConnectionId,
                'state_hash' => hash('sha256', $state),
                'browser_hash' => hash('sha256', $browserToken),
                'pkce_verifier' => $pkceVerifier,
                'expires_at' => now()->addMinutes(10),
                'return_url' => $returnUrl,
            ])->withRawState($state);
        });

        return [
            'authorization_url' => $provider->authorizationUrl($attempt),
            'state' => $state,
            'expires_in' => 600,
            'platform' => $platform->value,
        ];
    }

    private function ensureSafeReturnUrl(string $returnUrl): void
    {
        if ($this->isUnsafeReturnUrl($returnUrl)) {
            throw ValidationException::withMessages([
                'return_url' => ['The return URL must be a same-origin application path.'],
            ]);
        }
    }

    private function ensurePlatformSupportsOAuth(SocialPlatform $platform): void
    {
        if (! $this->platforms->get($platform)->supportsOAuth) {
            throw new PermanentPlatformFailure;
        }
    }

    private function isUnsafeReturnUrl(string $returnUrl): bool
    {
        return $returnUrl === '' || ! str_starts_with($returnUrl, '/') || str_starts_with($returnUrl, '//')
            || str_contains($returnUrl, '\\') || str_contains($returnUrl, "\r") || str_contains($returnUrl, "\n");
    }

    private function pkceVerifier(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }
}
