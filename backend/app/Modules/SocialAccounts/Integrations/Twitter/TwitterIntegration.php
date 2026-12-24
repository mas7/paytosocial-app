<?php

namespace App\Modules\SocialAccounts\Integrations\Twitter;

use App\Modules\Publishing\Contracts\SocialPublisher;
use App\Modules\Publishing\Data\PublishPayload;
use App\Modules\Publishing\Data\PublishResult;
use App\Modules\SocialAccounts\Contracts\ListsDestinations;
use App\Modules\SocialAccounts\Contracts\RefreshesSocialTokens;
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
use App\Modules\SocialAccounts\Exceptions\InvalidPublishRequest;
use App\Modules\SocialAccounts\Exceptions\PermanentPlatformFailure;
use App\Modules\SocialAccounts\Exceptions\TemporaryPlatformFailure;
use App\Modules\SocialAccounts\Integrations\Support\BeforePublication;
use App\Modules\SocialAccounts\Integrations\Support\GrantedScopes;
use App\Modules\SocialAccounts\Integrations\Support\ProviderHttp;
use App\Modules\SocialAccounts\Integrations\Support\TemporaryMedia;
use App\Modules\SocialAccounts\Models\SocialOAuthAttempt;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/** Exchanges Twitter OAuth codes, rotates tokens, and publishes tweets with images or one chunked video through API v2. */
final class TwitterIntegration implements ListsDestinations, RefreshesSocialTokens, SocialOAuthProvider, SocialPublisher
{
    public const SCOPES = ['tweet.read', 'users.read', 'tweet.write', 'media.write', 'offline.access'];

    private const MAX_PROCESSING_CHECKS = 20;

    /** @param int $segmentSize X asks for video segments of at most 5 MB. */
    public function __construct(private int $segmentSize = 4 * 1024 * 1024) {}

    public function authorizationUrl(SocialOAuthAttempt $attempt): string
    {
        $config = config('services.social.twitter', []);

        return 'https://twitter.com/i/oauth2/authorize?'.http_build_query([
            'response_type' => 'code',
            'client_id' => $config['client_id'] ?? '',
            'redirect_uri' => $config['redirect_uri'] ?? '',
            'scope' => implode(' ', self::SCOPES),
            'state' => $attempt->rawState(),
            'code_challenge' => $attempt->pkceChallenge(),
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function exchangeCode(string $code, SocialOAuthAttempt $attempt): ConnectedLogin
    {
        $config = config('services.social.twitter', []);
        $tokens = ProviderHttp::postForm(
            'https://api.twitter.com/2/oauth2/token',
            [
                'code' => $code,
                'grant_type' => 'authorization_code',
                'redirect_uri' => $config['redirect_uri'] ?? '',
                'code_verifier' => $attempt->pkceVerifier() ?? '',
            ],
            ['Authorization' => 'Basic '.base64_encode(($config['client_id'] ?? '').':'.($config['client_secret'] ?? ''))],
        );
        $tokenSet = $this->tokenSet($tokens, 7200);
        $user = $this->user($tokenSet->accessToken());

        return new ConnectedLogin(
            provider: ConnectionProvider::X,
            remoteUserId: $user->externalId,
            name: $user->name,
            avatarUrl: $user->avatarUrl,
            scopes: GrantedScopes::from($tokens, self::SCOPES),
            tokens: $tokenSet,
        );
    }

    /** An X login posts as the user who signed in. */
    public function destinations(ConnectionCredentials $credentials): array
    {
        return [$this->user($credentials->tokens()->accessToken())];
    }

    public function refresh(TokenSet $tokens): TokenSet
    {
        $config = config('services.social.twitter', []);
        $response = ProviderHttp::postForm(
            'https://api.twitter.com/2/oauth2/token',
            [
                'refresh_token' => $tokens->refreshToken() ?? '',
                'grant_type' => 'refresh_token',
            ],
            ['Authorization' => 'Basic '.base64_encode(($config['client_id'] ?? '').':'.($config['client_secret'] ?? ''))],
        );

        return $this->tokenSet($response, 7200, $tokens->refreshToken());
    }

    public function publish(PublishingChannel $channel, PublishPayload $payload, string $idempotencyKey): PublishResult
    {
        $token = $channel->accessToken();
        $mediaIds = BeforePublication::run(fn (): array => $this->uploadMedia($token, array_slice($payload->mediaUrls, 0, 4)));

        $body = ['text' => $payload->content];
        if ($mediaIds !== []) {
            $body['media'] = ['media_ids' => $mediaIds];
        }

        $tweet = ProviderHttp::postJson('https://api.twitter.com/2/tweets', $body, ['Authorization' => 'Bearer '.$token]);
        $postId = $tweet['data']['id'] ?? null;
        if (! is_string($postId) || $postId === '') {
            throw new InvalidPlatformPayload;
        }

        return new PublishResult($postId, 'https://twitter.com/'.$channel->externalId.'/status/'.$postId);
    }

    /**
     * @param  list<string>  $mediaUrls
     * @return list<string>
     */
    private function uploadMedia(string $token, array $mediaUrls): array
    {
        $mediaIds = [];

        foreach ($mediaUrls as $mediaUrl) {
            $mediaIds[] = TemporaryMedia::download($mediaUrl, function (TemporaryMedia $media) use ($token, $mediaUrls): string {
                if (! str_starts_with($media->contentType, 'video/')) {
                    return $this->uploadImage($token, $media);
                }

                if (count($mediaUrls) > 1) {
                    throw new InvalidPublishRequest('X posts can have one video or up to four images.');
                }

                return $this->uploadVideo($token, $media);
            });
        }

        return $mediaIds;
    }

    private function uploadImage(string $token, TemporaryMedia $media): string
    {
        $category = $this->imageCategory($media->contentType);

        try {
            $response = Http::timeout(30)
                ->withToken($token)
                ->attach('media', $media->read(0, $media->size), 'media')
                ->post('https://api.x.com/2/media/upload', ['media_category' => $category]);
        } catch (ConnectionException) {
            throw new TemporaryPlatformFailure;
        }

        return $this->mediaId(ProviderHttp::json($response));
    }

    private function imageCategory(string $contentType): string
    {
        if (str_starts_with($contentType, 'image/gif')) {
            return 'tweet_gif';
        }

        if (str_starts_with($contentType, 'image/')) {
            return 'tweet_image';
        }

        throw new InvalidPublishRequest('X posts support images, GIFs, and videos.');
    }

    /** Videos use the chunked initialize, append, and finalize flow, then wait for X to process them. */
    private function uploadVideo(string $token, TemporaryMedia $video): string
    {
        $mediaId = $this->mediaId(ProviderHttp::postJson('https://api.x.com/2/media/upload/initialize', [
            'media_type' => $video->contentType,
            'total_bytes' => $video->size,
            'media_category' => 'tweet_video',
        ], ['Authorization' => 'Bearer '.$token]));

        foreach ($video->chunks($this->segmentSize) as $index => $segment) {
            $this->appendSegment($token, $mediaId, $index, $segment);
        }

        $finalized = ProviderHttp::postJson("https://api.x.com/2/media/upload/{$mediaId}/finalize", [], ['Authorization' => 'Bearer '.$token]);
        $this->waitForProcessing($token, $mediaId, $finalized['data']['processing_info'] ?? null);

        return $mediaId;
    }

    private function appendSegment(string $token, string $mediaId, int $index, string $segment): void
    {
        try {
            $response = Http::timeout(120)
                ->withToken($token)
                ->attach('media', $segment, 'media')
                ->post("https://api.x.com/2/media/upload/{$mediaId}/append", ['segment_index' => $index]);
        } catch (ConnectionException) {
            throw new TemporaryPlatformFailure;
        }

        ProviderHttp::ensureSuccessful($response);
    }

    /** @param array<string, mixed>|null $processing */
    private function waitForProcessing(string $token, string $mediaId, ?array $processing): void
    {
        for ($check = 0; $check < self::MAX_PROCESSING_CHECKS; $check++) {
            $state = $processing['state'] ?? 'succeeded';

            if ($state === 'succeeded') {
                return;
            }

            if ($state === 'failed') {
                throw new PermanentPlatformFailure('X could not process the video.');
            }

            Sleep::for(min((int) ($processing['check_after_secs'] ?? 5), 30))->seconds();

            $status = ProviderHttp::get('https://api.x.com/2/media/upload?'.http_build_query(['media_id' => $mediaId, 'command' => 'STATUS']), ['Authorization' => 'Bearer '.$token]);
            $processing = $status['data']['processing_info'] ?? null;
        }

        throw new PermanentPlatformFailure('X did not finish processing the video in time.');
    }

    /** @param array<string, mixed> $response */
    private function mediaId(array $response): string
    {
        $mediaId = $response['data']['id'] ?? null;

        if (! is_string($mediaId) || $mediaId === '') {
            throw new InvalidPlatformPayload;
        }

        return $mediaId;
    }

    private function user(string $accessToken): Destination
    {
        $data = ProviderHttp::get(
            'https://api.twitter.com/2/users/me?user.fields=name,profile_image_url',
            ['Authorization' => 'Bearer '.$accessToken],
        )['data'] ?? null;

        if (! is_array($data) || ! is_string($data['id'] ?? null) || ! is_string($data['username'] ?? null) || $data['id'] === '' || $data['username'] === '') {
            throw new InvalidPlatformPayload;
        }

        return new Destination(
            externalId: $data['id'],
            platform: SocialPlatform::Twitter,
            kind: ChannelKind::Profile,
            name: is_string($data['name'] ?? null) && $data['name'] !== '' ? $data['name'] : $data['username'],
            handle: $data['username'],
            avatarUrl: is_string($data['profile_image_url'] ?? null) ? $data['profile_image_url'] : null,
        );
    }

    /** @param array<string, mixed> $data */
    private function tokenSet(array $data, int $defaultLifetime, ?string $fallbackRefreshToken = null): TokenSet
    {
        $accessToken = $data['access_token'] ?? null;
        if (! is_string($accessToken) || $accessToken === '') {
            throw new InvalidPlatformPayload;
        }

        $lifetime = is_numeric($data['expires_in'] ?? null) ? (int) $data['expires_in'] : $defaultLifetime;

        return new TokenSet(
            $accessToken,
            is_string($data['refresh_token'] ?? null) ? $data['refresh_token'] : $fallbackRefreshToken,
            CarbonImmutable::now()->addSeconds($lifetime),
            null,
        );
    }
}
