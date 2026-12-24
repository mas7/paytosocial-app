<?php

namespace App\Modules\SocialAccounts\Integrations\Instagram;

use App\Modules\SocialAccounts\Contracts\ListsDestinations;
use App\Modules\SocialAccounts\Contracts\RefreshesSocialTokens;
use App\Modules\SocialAccounts\Contracts\SocialOAuthProvider;
use App\Modules\SocialAccounts\Data\ConnectedLogin;
use App\Modules\SocialAccounts\Data\ConnectionCredentials;
use App\Modules\SocialAccounts\Data\Destination;
use App\Modules\SocialAccounts\Data\TokenSet;
use App\Modules\SocialAccounts\Enums\ChannelKind;
use App\Modules\SocialAccounts\Enums\ConnectionProvider;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Exceptions\AuthenticationExpired;
use App\Modules\SocialAccounts\Exceptions\InvalidPlatformPayload;
use App\Modules\SocialAccounts\Integrations\Support\ProviderHttp;
use App\Modules\SocialAccounts\Models\SocialOAuthAttempt;
use Carbon\CarbonImmutable;

/**
 * Instagram Login: one Instagram professional account signs in directly,
 * with no Facebook Page. The login holds a 60-day token that is renewed with
 * itself (there is no refresh token), and its one destination is the account
 * itself. Publishing goes through InstagramIntegration on graph.instagram.com.
 */
final class InstagramLoginIntegration implements ListsDestinations, RefreshesSocialTokens, SocialOAuthProvider
{
    public const SCOPES = ['instagram_business_basic', 'instagram_business_content_publish'];

    private const GRAPH = 'https://graph.instagram.com';

    private const DEFAULT_LIFETIME_SECONDS = 60 * 24 * 60 * 60;

    /** Graph's code for an expired, revoked or otherwise invalid access token. */
    private const INVALID_TOKEN = 190;

    /** @var list<string> account types that can publish through the API */
    private const PROFESSIONAL_ACCOUNTS = ['BUSINESS', 'MEDIA_CREATOR'];

    public function authorizationUrl(SocialOAuthAttempt $attempt): string
    {
        $config = config('services.social.instagram_login', []);

        return 'https://www.instagram.com/oauth/authorize?'.http_build_query([
            'client_id' => $config['app_id'] ?? '',
            'redirect_uri' => $config['redirect_uri'] ?? '',
            'response_type' => 'code',
            'state' => $attempt->rawState(),
            'scope' => implode(',', self::SCOPES),
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** Swaps the code for a short-lived token, that for a long-lived one, and reads the account it belongs to. */
    public function exchangeCode(string $code, SocialOAuthAttempt $attempt): ConnectedLogin
    {
        $config = config('services.social.instagram_login', []);
        $shortLived = $this->shortLivedToken(ProviderHttp::postForm('https://api.instagram.com/oauth/access_token', [
            'client_id' => $config['app_id'] ?? '',
            'client_secret' => $config['app_secret'] ?? '',
            'grant_type' => 'authorization_code',
            'redirect_uri' => $config['redirect_uri'] ?? '',
            'code' => $code,
        ]));

        $tokens = $this->tokenSet($this->graphGet(self::GRAPH.'/access_token?'.http_build_query([
            'grant_type' => 'ig_exchange_token',
            'client_secret' => $config['app_secret'] ?? '',
            'access_token' => $shortLived['access_token'],
        ], '', '&', PHP_QUERY_RFC3986)));
        $account = $this->account($tokens->accessToken());

        return new ConnectedLogin(
            provider: ConnectionProvider::InstagramLogin,
            remoteUserId: $account['user_id'],
            name: $account['name'],
            avatarUrl: $account['avatar_url'],
            scopes: $shortLived['permissions'] ?? self::SCOPES,
            tokens: $tokens,
        );
    }

    /** Exactly one: the account that signed in, which can publish only as a professional account. */
    public function destinations(ConnectionCredentials $credentials): array
    {
        $account = $this->account($credentials->tokens()->accessToken());
        $canPublish = in_array($account['account_type'], self::PROFESSIONAL_ACCOUNTS, true);

        return [new Destination(
            externalId: $account['user_id'],
            platform: SocialPlatform::Instagram,
            kind: ChannelKind::BusinessAccount,
            name: $account['name'],
            handle: $account['username'],
            avatarUrl: $account['avatar_url'],
            canPublish: $canPublish,
            reason: $canPublish ? null : 'Switch this Instagram account to a professional (Business or Creator) account',
        )];
    }

    /** Instagram renews a long-lived token that is still valid; a rejected one needs a reconnect. */
    public function refresh(TokenSet $tokens): TokenSet
    {
        return $this->tokenSet($this->graphGet(self::GRAPH.'/refresh_access_token?'.http_build_query([
            'grant_type' => 'ig_refresh_token',
            'access_token' => $tokens->accessToken(),
        ], '', '&', PHP_QUERY_RFC3986)));
    }

    /**
     * Instagram answers the code exchange either flat or wrapped in a data list.
     *
     * @param  array<string, mixed>  $response
     * @return array{access_token: string, permissions?: list<string>}
     */
    private function shortLivedToken(array $response): array
    {
        $token = is_array($response['data'][0] ?? null) ? $response['data'][0] : $response;
        $accessToken = $token['access_token'] ?? null;

        if (! is_string($accessToken) || $accessToken === '') {
            throw new InvalidPlatformPayload;
        }

        $permissions = $token['permissions'] ?? null;
        $permissions = is_string($permissions) ? explode(',', $permissions) : $permissions;

        if (! is_array($permissions)) {
            return ['access_token' => $accessToken];
        }

        $granted = array_values(array_filter(array_map(fn (mixed $scope): string => is_string($scope) ? trim($scope) : '', $permissions)));

        return $granted === [] ? ['access_token' => $accessToken] : ['access_token' => $accessToken, 'permissions' => $granted];
    }

    /** @return array{user_id: string, username: string, name: string, avatar_url: string|null, account_type: string|null} */
    private function account(string $accessToken): array
    {
        $me = $this->graphGet(self::GRAPH.'/v21.0/me?fields=user_id,username,name,profile_picture_url,account_type', ['Authorization' => 'Bearer '.$accessToken]);
        $userId = $me['user_id'] ?? null;
        $username = $me['username'] ?? null;

        if (! (is_string($userId) || is_int($userId)) || (string) $userId === '' || ! is_string($username) || $username === '') {
            throw new InvalidPlatformPayload;
        }

        return [
            'user_id' => (string) $userId,
            'username' => $username,
            'name' => is_string($me['name'] ?? null) && $me['name'] !== '' ? $me['name'] : $username,
            'avatar_url' => is_string($me['profile_picture_url'] ?? null) ? $me['profile_picture_url'] : null,
            'account_type' => is_string($me['account_type'] ?? null) ? $me['account_type'] : null,
        ];
    }

    /** @param array<string, mixed> $data */
    private function tokenSet(array $data): TokenSet
    {
        $accessToken = $data['access_token'] ?? null;

        if (! is_string($accessToken) || $accessToken === '') {
            throw new InvalidPlatformPayload;
        }

        $lifetime = is_numeric($data['expires_in'] ?? null) ? (int) $data['expires_in'] : self::DEFAULT_LIFETIME_SECONDS;

        return new TokenSet($accessToken, null, CarbonImmutable::now()->addSeconds($lifetime), null);
    }

    /**
     * Graph reports an invalid token as HTTP 400 with error code 190, which
     * would otherwise read as a permanent failure.
     *
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    private function graphGet(string $url, array $headers = []): array
    {
        $response = ProviderHttp::getResponse($url, $headers);

        if ($response->status() === 400 && $response->json('error.code') === self::INVALID_TOKEN) {
            throw new AuthenticationExpired;
        }

        return ProviderHttp::json($response);
    }
}
