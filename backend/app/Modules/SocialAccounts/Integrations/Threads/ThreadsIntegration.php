<?php

namespace App\Modules\SocialAccounts\Integrations\Threads;

use App\Exceptions\DomainException;
use App\Modules\Publishing\Contracts\SocialPublisher;
use App\Modules\Publishing\Data\PublishPayload;
use App\Modules\Publishing\Data\PublishResult;
use App\Modules\SocialAccounts\Contracts\ListsDestinations;
use App\Modules\SocialAccounts\Contracts\SocialOAuthProvider;
use App\Modules\SocialAccounts\Data\ConnectedLogin;
use App\Modules\SocialAccounts\Data\ConnectionCredentials;
use App\Modules\SocialAccounts\Data\Destination;
use App\Modules\SocialAccounts\Data\PublishingChannel;
use App\Modules\SocialAccounts\Data\TokenSet;
use App\Modules\SocialAccounts\Enums\ChannelKind;
use App\Modules\SocialAccounts\Enums\ConnectionProvider;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Exceptions\InvalidPlatformPayload;
use App\Modules\SocialAccounts\Integrations\Support\BeforePublication;
use App\Modules\SocialAccounts\Integrations\Support\ProviderHttp;
use App\Modules\SocialAccounts\Models\SocialOAuthAttempt;
use Carbon\CarbonImmutable;

/** Connects Threads accounts and publishes text or media containers through the Threads API. */
final class ThreadsIntegration implements ListsDestinations, SocialOAuthProvider, SocialPublisher
{
    public const SCOPES = ['threads_basic', 'threads_content_publish'];

    public function authorizationUrl(SocialOAuthAttempt $attempt): string
    {
        $config = config('services.social.threads', []);

        return 'https://threads.net/oauth/authorize?'.http_build_query([
            'client_id' => $config['app_id'] ?? '',
            'redirect_uri' => $config['redirect_uri'] ?? '',
            'scope' => implode(',', self::SCOPES),
            'response_type' => 'code',
            'state' => $attempt->rawState(),
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function exchangeCode(string $code, SocialOAuthAttempt $attempt): ConnectedLogin
    {
        $config = config('services.social.threads', []);
        $short = ProviderHttp::get('https://graph.threads.net/oauth/access_token?'.http_build_query([
            'client_id' => $config['app_id'] ?? '',
            'redirect_uri' => $config['redirect_uri'] ?? '',
            'client_secret' => $config['app_secret'] ?? '',
            'code' => $code,
        ], '', '&', PHP_QUERY_RFC3986));
        $shortToken = $short['access_token'] ?? null;
        if (! is_string($shortToken) || $shortToken === '') {
            throw new InvalidPlatformPayload;
        }

        $long = ProviderHttp::get('https://graph.threads.net/access_token?'.http_build_query([
            'grant_type' => 'th_exchange_token',
            'client_secret' => $config['app_secret'] ?? '',
            'access_token' => $shortToken,
        ], '', '&', PHP_QUERY_RFC3986));
        $accessToken = is_string($long['access_token'] ?? null) ? $long['access_token'] : $shortToken;
        $profile = $this->profile($accessToken);

        return new ConnectedLogin(
            provider: ConnectionProvider::Threads,
            remoteUserId: $profile->externalId,
            name: $profile->name,
            avatarUrl: $profile->avatarUrl,
            scopes: self::SCOPES,
            tokens: new TokenSet($accessToken, null, CarbonImmutable::now()->addSeconds((int) ($long['expires_in'] ?? 5184000)), null),
        );
    }

    /** A Threads login publishes to its own profile. */
    public function destinations(ConnectionCredentials $credentials): array
    {
        return [$this->profile($credentials->tokens()->accessToken())];
    }

    public function publish(PublishingChannel $channel, PublishPayload $payload, string $idempotencyKey): PublishResult
    {
        $mediaUrl = $payload->mediaUrls[0] ?? null;
        $body = [
            'media_type' => $mediaUrl === null ? 'TEXT' : 'IMAGE',
            'text' => $payload->content,
            'access_token' => $channel->accessToken(),
        ];
        if ($mediaUrl !== null) {
            $body['image_url'] = $mediaUrl;
        }

        $containerId = BeforePublication::run(function () use ($channel, $body): string {
            $containerId = ProviderHttp::postForm('https://graph.threads.net/v1.0/'.rawurlencode($channel->externalId).'/threads', $body)['id'] ?? null;

            return is_string($containerId) && $containerId !== '' ? $containerId : throw new InvalidPlatformPayload;
        });

        $published = ProviderHttp::postForm('https://graph.threads.net/v1.0/'.rawurlencode($channel->externalId).'/threads_publish', [
            'creation_id' => $containerId,
            'access_token' => $channel->accessToken(),
        ]);
        $postId = $published['id'] ?? null;
        if (! is_string($postId) || $postId === '') {
            throw new InvalidPlatformPayload;
        }

        return new PublishResult($postId, $this->permalink($postId, $channel->accessToken()) ?? 'https://www.threads.com/@'.$channel->handle);
    }

    /**
     * Threads links a post by a short code, not the id publishing returns, so the link is
     * read back. The post is already live, so a failed lookup only costs the link.
     */
    private function permalink(string $postId, string $accessToken): ?string
    {
        try {
            $details = ProviderHttp::get('https://graph.threads.net/v1.0/'.rawurlencode($postId).'?'.http_build_query([
                'fields' => 'permalink',
                'access_token' => $accessToken,
            ], '', '&', PHP_QUERY_RFC3986));
        } catch (DomainException) {
            return null;
        }

        return is_string($details['permalink'] ?? null) && $details['permalink'] !== '' ? $details['permalink'] : null;
    }

    private function profile(string $accessToken): Destination
    {
        $profile = ProviderHttp::get('https://graph.threads.net/v1.0/me?fields=id,username,name,threads_profile_picture_url&access_token='.$accessToken);
        $userId = $profile['id'] ?? null;
        $username = $profile['username'] ?? null;
        if (! is_string($userId) || ! is_string($username) || $userId === '' || $username === '') {
            throw new InvalidPlatformPayload;
        }

        return new Destination(
            externalId: $userId,
            platform: SocialPlatform::Threads,
            kind: ChannelKind::Profile,
            name: is_string($profile['name'] ?? null) && $profile['name'] !== '' ? $profile['name'] : $username,
            handle: $username,
            avatarUrl: is_string($profile['threads_profile_picture_url'] ?? null) ? $profile['threads_profile_picture_url'] : null,
        );
    }
}
