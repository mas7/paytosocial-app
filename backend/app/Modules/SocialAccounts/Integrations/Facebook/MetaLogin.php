<?php

namespace App\Modules\SocialAccounts\Integrations\Facebook;

use App\Exceptions\DomainException;
use App\Modules\SocialAccounts\Data\ConnectedLogin;
use App\Modules\SocialAccounts\Data\TokenSet;
use App\Modules\SocialAccounts\Enums\ConnectionProvider;
use App\Modules\SocialAccounts\Exceptions\InvalidPlatformPayload;
use App\Modules\SocialAccounts\Integrations\Support\ProviderHttp;
use Carbon\CarbonImmutable;

/**
 * The Facebook Login exchange that Facebook and Instagram share: both yield a
 * facebook_login connection keyed by the Facebook user id, holding a
 * long-lived user token and the permissions that were granted.
 */
final class MetaLogin
{
    private const GRAPH = 'https://graph.facebook.com/v21.0';

    /**
     * @param  array<string, mixed>  $config  the app id, secret and redirect URI for the platform being connected
     * @param  list<string>  $requestedScopes  used as the granted list when Graph does not report one
     */
    public static function exchange(string $code, array $config, array $requestedScopes): ConnectedLogin
    {
        $shortLived = ProviderHttp::get(self::GRAPH.'/oauth/access_token?'.http_build_query([
            'client_id' => $config['app_id'] ?? '',
            'client_secret' => $config['app_secret'] ?? '',
            'code' => $code,
            'redirect_uri' => $config['redirect_uri'] ?? '',
        ], '', '&', PHP_QUERY_RFC3986));
        $accessToken = $shortLived['access_token'] ?? null;
        if (! is_string($accessToken) || $accessToken === '') {
            throw new InvalidPlatformPayload;
        }

        $longLived = ProviderHttp::get(self::GRAPH.'/oauth/access_token?'.http_build_query([
            'grant_type' => 'fb_exchange_token',
            'client_id' => $config['app_id'] ?? '',
            'client_secret' => $config['app_secret'] ?? '',
            'fb_exchange_token' => $accessToken,
        ], '', '&', PHP_QUERY_RFC3986));
        $accessToken = is_string($longLived['access_token'] ?? null) ? $longLived['access_token'] : $accessToken;

        $profile = ProviderHttp::get(self::GRAPH.'/me?fields=id,name,picture', ['Authorization' => 'Bearer '.$accessToken]);
        $id = $profile['id'] ?? null;
        $name = $profile['name'] ?? null;
        if (! is_string($id) || ! is_string($name) || $id === '' || $name === '') {
            throw new InvalidPlatformPayload;
        }

        return new ConnectedLogin(
            provider: ConnectionProvider::FacebookLogin,
            remoteUserId: $id,
            name: $name,
            avatarUrl: is_string($profile['picture']['data']['url'] ?? null) ? $profile['picture']['data']['url'] : null,
            scopes: self::grantedScopes($accessToken, $config) ?? $requestedScopes,
            tokens: new TokenSet(
                accessToken: $accessToken,
                refreshToken: null,
                accessTokenExpiresAt: CarbonImmutable::now()->addSeconds((int) ($longLived['expires_in'] ?? 5184000)),
                refreshTokenExpiresAt: null,
            ),
        );
    }

    /**
     * The permissions the person granted, which may be fewer than requested.
     *
     * @param  array<string, mixed>  $config
     * @return list<string>|null null when Graph does not say
     */
    private static function grantedScopes(string $accessToken, array $config): ?array
    {
        try {
            $debug = ProviderHttp::get(self::GRAPH.'/debug_token?'.http_build_query([
                'input_token' => $accessToken,
                'access_token' => ($config['app_id'] ?? '').'|'.($config['app_secret'] ?? ''),
            ], '', '&', PHP_QUERY_RFC3986));
        } catch (DomainException) {
            return null;
        }

        $scopes = $debug['data']['scopes'] ?? null;

        return is_array($scopes) ? array_values(array_filter($scopes, 'is_string')) : null;
    }
}
