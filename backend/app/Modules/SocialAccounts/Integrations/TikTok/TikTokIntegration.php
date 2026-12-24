<?php

namespace App\Modules\SocialAccounts\Integrations\TikTok;

use App\Modules\Publishing\Contracts\ConfirmsPublication;
use App\Modules\Publishing\Contracts\SocialPublisher;
use App\Modules\Publishing\Data\PublishPayload;
use App\Modules\Publishing\Data\PublishResult;
use App\Modules\SocialAccounts\Contracts\ListsChannelOptions;
use App\Modules\SocialAccounts\Contracts\ListsDestinations;
use App\Modules\SocialAccounts\Contracts\RefreshesSocialTokens;
use App\Modules\SocialAccounts\Contracts\SocialOAuthProvider;
use App\Modules\SocialAccounts\Data\ChannelOptions;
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
use App\Modules\SocialAccounts\Exceptions\PublicationNotStarted;
use App\Modules\SocialAccounts\Exceptions\TemporaryPlatformFailure;
use App\Modules\SocialAccounts\Integrations\Support\BeforePublication;
use App\Modules\SocialAccounts\Integrations\Support\GrantedScopes;
use App\Modules\SocialAccounts\Integrations\Support\ProviderHttp;
use App\Modules\SocialAccounts\Integrations\Support\TemporaryMedia;
use App\Modules\SocialAccounts\Models\SocialOAuthAttempt;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Exchanges TikTok OAuth codes, rotates tokens, reads the creator's current
 * posting options, and publishes Direct Post videos in chunks, then confirms
 * them from the publish status.
 */
final class TikTokIntegration implements ConfirmsPublication, ListsChannelOptions, ListsDestinations, RefreshesSocialTokens, SocialOAuthProvider, SocialPublisher
{
    public const SCOPES = ['user.info.basic', 'video.publish'];

    /** @var array<string, string> TikTok's privacy levels with the words the composer shows */
    public const PRIVACY_LABELS = [
        'PUBLIC_TO_EVERYONE' => 'Everyone',
        'MUTUAL_FOLLOW_FRIENDS' => 'Friends',
        'FOLLOWER_OF_CREATOR' => 'Followers',
        'SELF_ONLY' => 'Only me',
    ];

    private const MAX_VIDEO_BYTES = 4 * 1024 * 1024 * 1024;

    /** @param int $chunkSize TikTok accepts 5–64 MB chunks; smaller videos go up in one chunk. */
    public function __construct(private int $chunkSize = 10 * 1024 * 1024) {}

    public function authorizationUrl(SocialOAuthAttempt $attempt): string
    {
        $config = config('services.social.tiktok', []);

        return 'https://www.tiktok.com/v2/auth/authorize/?'.http_build_query([
            'client_key' => $config['client_key'] ?? '',
            'response_type' => 'code',
            'scope' => implode(',', self::SCOPES),
            'redirect_uri' => $config['redirect_uri'] ?? '',
            'state' => $attempt->rawState(),
            // TikTok requires PKCE and, unlike the RFC, takes the SHA-256 of the verifier hex-encoded.
            'code_challenge' => hash('sha256', $attempt->pkceVerifier() ?? ''),
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function exchangeCode(string $code, SocialOAuthAttempt $attempt): ConnectedLogin
    {
        $config = config('services.social.tiktok', []);
        $tokens = ProviderHttp::postForm('https://open.tiktokapis.com/v2/oauth/token/', [
            'client_key' => $config['client_key'] ?? '',
            'client_secret' => $config['client_secret'] ?? '',
            'code' => $code,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $config['redirect_uri'] ?? '',
            'code_verifier' => $attempt->pkceVerifier() ?? '',
        ]);
        $openId = $tokens['open_id'] ?? null;
        if (! is_string($openId) || $openId === '') {
            throw new InvalidPlatformPayload;
        }

        $tokenSet = $this->tokenSet($tokens, 86400);
        $creator = $this->creator($tokenSet->accessToken(), $openId);

        return new ConnectedLogin(
            provider: ConnectionProvider::TikTok,
            remoteUserId: $creator->externalId,
            name: $creator->name,
            avatarUrl: $creator->avatarUrl,
            scopes: GrantedScopes::from($tokens, self::SCOPES),
            tokens: $tokenSet,
        );
    }

    /** A TikTok login publishes as the creator who signed in. */
    public function destinations(ConnectionCredentials $credentials): array
    {
        return [$this->creator($credentials->tokens()->accessToken(), $credentials->remoteUserId)];
    }

    public function refresh(TokenSet $tokens): TokenSet
    {
        $config = config('services.social.tiktok', []);
        $response = ProviderHttp::postForm('https://open.tiktokapis.com/v2/oauth/token/', [
            'client_key' => $config['client_key'] ?? '',
            'client_secret' => $config['client_secret'] ?? '',
            'grant_type' => 'refresh_token',
            'refresh_token' => $tokens->refreshToken() ?? '',
        ]);

        return $this->tokenSet($response, 86400, $tokens->refreshToken());
    }

    /**
     * The creator's privacy levels, profile and turned-off interactions, read
     * fresh from creator_info as TikTok requires before every post. A creator
     * TikTok is not accepting posts from right now is listed as unavailable.
     */
    public function options(PublishingChannel $channel, string $name, array $params): ChannelOptions
    {
        if ($name !== 'creator_info') {
            throw new InvalidArgumentException("TikTok has no [{$name}] option.");
        }

        [$errorCode, $creator] = $this->queryCreatorInfo($channel->accessToken());

        if ($errorCode !== 'ok') {
            return new ChannelOptions($name, false, "TikTok is not accepting new posts from this account right now ({$errorCode}).", []);
        }

        $levels = is_array($creator['privacy_level_options'] ?? null) ? $creator['privacy_level_options'] : [];
        $options = [];

        foreach ($levels as $level) {
            if (is_string($level) && array_key_exists($level, self::PRIVACY_LABELS)) {
                $options[] = ['value' => $level, 'label' => self::PRIVACY_LABELS[$level]];
            }
        }

        return new ChannelOptions(
            name: $name,
            available: $options !== [],
            reason: $options === [] ? 'TikTok lists no privacy level this account can post with.' : null,
            options: $options,
            creator: [
                'nickname' => is_string($creator['creator_nickname'] ?? null) ? $creator['creator_nickname'] : null,
                'username' => is_string($creator['creator_username'] ?? null) ? $creator['creator_username'] : null,
                'avatar_url' => is_string($creator['creator_avatar_url'] ?? null) ? $creator['creator_avatar_url'] : null,
                'max_video_post_duration_sec' => is_int($creator['max_video_post_duration_sec'] ?? null) ? $creator['max_video_post_duration_sec'] : null,
            ],
            interactions: [
                'comment_disabled' => ($creator['comment_disabled'] ?? false) === true,
                'duet_disabled' => ($creator['duet_disabled'] ?? false) === true,
                'stitch_disabled' => ($creator['stitch_disabled'] ?? false) === true,
            ],
        );
    }

    public function publish(PublishingChannel $channel, PublishPayload $payload, string $idempotencyKey): PublishResult
    {
        $videoUrl = $payload->mediaUrls[0] ?? throw new InvalidPublishRequest('TikTok posts need a video.');
        $settings = $payload->platformSettings ?? [];
        $privacy = $settings['privacy_level'] ?? null;

        if (! is_string($privacy) || $privacy === '') {
            throw new InvalidPublishRequest('Choose who can view this TikTok video.');
        }

        $token = $channel->accessToken();
        $creator = BeforePublication::run(fn (): array => $this->creatorInfo($token));
        $this->ensurePrivacyIsAllowed($creator, $privacy);

        return TemporaryMedia::download($videoUrl, function (TemporaryMedia $video) use ($token, $payload, $privacy, $settings, $creator): PublishResult {
            $this->ensureIsUploadableVideo($video, $creator);

            $chunkSize = min($video->size, $this->chunkSize);
            $init = BeforePublication::run(fn (): array => ProviderHttp::postJson('https://open.tiktokapis.com/v2/post/publish/video/init/', [
                'post_info' => [
                    'title' => $payload->content,
                    'privacy_level' => $privacy,
                    'disable_comment' => (bool) ($settings['disable_comment'] ?? false) || ($creator['comment_disabled'] ?? false) === true,
                    'disable_duet' => (bool) ($settings['disable_duet'] ?? false) || ($creator['duet_disabled'] ?? false) === true,
                    'disable_stitch' => (bool) ($settings['disable_stitch'] ?? false) || ($creator['stitch_disabled'] ?? false) === true,
                    'brand_content_toggle' => (bool) ($settings['brand_content_toggle'] ?? false),
                    'brand_organic_toggle' => (bool) ($settings['brand_organic_toggle'] ?? false),
                ],
                'source_info' => [
                    'source' => 'FILE_UPLOAD',
                    'video_size' => $video->size,
                    'chunk_size' => $chunkSize,
                    'total_chunk_count' => intdiv($video->size, $chunkSize),
                ],
            ], ['Authorization' => 'Bearer '.$token]));
            $publishId = $init['data']['publish_id'] ?? null;
            $uploadUrl = $init['data']['upload_url'] ?? null;

            if (! is_string($publishId) || ! is_string($uploadUrl) || $publishId === '' || $uploadUrl === '') {
                throw new PublicationNotStarted(new InvalidPlatformPayload);
            }

            $this->uploadChunks($uploadUrl, $video, $chunkSize);

            return PublishResult::processing($publishId);
        });
    }

    /**
     * Direct Post is asynchronous: TikTok processes the upload after the last
     * chunk, and the public post ID only exists once the status is complete.
     */
    public function confirm(PublishingChannel $channel, string $providerReference): PublishResult
    {
        $response = ProviderHttp::postJson(
            'https://open.tiktokapis.com/v2/post/publish/status/fetch/',
            ['publish_id' => $providerReference],
            ['Authorization' => 'Bearer '.$channel->accessToken()],
        );

        if (($response['error']['code'] ?? 'ok') !== 'ok') {
            throw new TemporaryPlatformFailure;
        }

        $status = $response['data'] ?? [];

        return match ($status['status'] ?? null) {
            'PUBLISH_COMPLETE' => $this->publishedResult($channel, $providerReference, $status),
            'FAILED' => throw new PermanentPlatformFailure('TikTok could not publish the video ('.($status['fail_reason'] ?? 'unknown reason').').'),
            default => PublishResult::processing($providerReference),
        };
    }

    /**
     * TikTok answers some refusals, such as posting limits, with HTTP 200 and
     * an error code, so the code is checked as well as the status.
     *
     * @return array<string, mixed>
     */
    private function creatorInfo(string $token): array
    {
        [$errorCode, $creator] = $this->queryCreatorInfo($token);

        if ($errorCode !== 'ok') {
            throw new PermanentPlatformFailure("TikTok refused new posts from this account ({$errorCode}).");
        }

        return $creator;
    }

    /**
     * The one creator_info call behind both the options list and the check
     * before publishing: TikTok's error code ('ok' when the creator can post)
     * and the creator's data.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function queryCreatorInfo(string $token): array
    {
        $response = ProviderHttp::postJson('https://open.tiktokapis.com/v2/post/publish/creator_info/query/', [], ['Authorization' => 'Bearer '.$token]);
        $errorCode = $response['error']['code'] ?? 'ok';

        if ($errorCode !== 'ok') {
            return [is_string($errorCode) ? $errorCode : 'unknown_error', []];
        }

        return ['ok', is_array($response['data'] ?? null) ? $response['data'] : throw new InvalidPlatformPayload];
    }

    /** @param array<string, mixed> $creator */
    private function ensurePrivacyIsAllowed(array $creator, string $privacy): void
    {
        $allowed = is_array($creator['privacy_level_options'] ?? null) ? $creator['privacy_level_options'] : [];

        if (! in_array($privacy, $allowed, true)) {
            throw new InvalidPublishRequest("This TikTok account cannot post with privacy level {$privacy}.");
        }
    }

    /** @param array<string, mixed> $creator */
    private function ensureIsUploadableVideo(TemporaryMedia $video, array $creator): void
    {
        if (! str_starts_with($video->contentType, 'video/')) {
            throw new InvalidPublishRequest('TikTok posts need a video.');
        }

        if ($video->size > self::MAX_VIDEO_BYTES) {
            throw new InvalidPublishRequest('TikTok videos can be at most 4 GB.');
        }

        $maxSeconds = $creator['max_video_post_duration_sec'] ?? null;
        $duration = $video->durationInSeconds();

        if (is_int($maxSeconds) && $duration !== null && $duration > $maxSeconds) {
            throw new InvalidPublishRequest("This TikTok account can post videos up to {$maxSeconds} seconds long.");
        }
    }

    /**
     * Chunks go up in order. The last chunk also carries the bytes left over
     * after the full-size chunks, as TikTok's chunk count rule requires.
     * TikTok starts posting once it has the last chunk, so only that chunk
     * can leave the outcome unknown.
     */
    private function uploadChunks(string $uploadUrl, TemporaryMedia $video, int $chunkSize): void
    {
        $chunkCount = intdiv($video->size, $chunkSize);

        for ($index = 0; $index < $chunkCount; $index++) {
            $start = $index * $chunkSize;
            $end = $index === $chunkCount - 1 ? $video->size - 1 : $start + $chunkSize - 1;

            $send = fn () => ProviderHttp::ensureSuccessful(ProviderHttp::upload('PUT', $uploadUrl, $video->read($start, $end - $start + 1), [
                'Content-Type' => $video->contentType,
                'Content-Range' => "bytes {$start}-{$end}/{$video->size}",
            ]));

            $index === $chunkCount - 1 ? $send() : BeforePublication::run($send);
        }
    }

    /** @param array<string, mixed> $status */
    private function publishedResult(PublishingChannel $channel, string $publishId, array $status): PublishResult
    {
        $postId = $status['publicaly_available_post_id'][0] ?? null;
        $profileUrl = 'https://www.tiktok.com/@'.$channel->handle;

        return is_scalar($postId)
            ? new PublishResult((string) $postId, "{$profileUrl}/video/{$postId}")
            : new PublishResult($publishId, $profileUrl);
    }

    private function creator(string $accessToken, string $openId): Destination
    {
        $user = ProviderHttp::get('https://open.tiktokapis.com/v2/user/info/?fields=open_id,union_id,avatar_url,display_name', ['Authorization' => 'Bearer '.$accessToken])['data']['user'] ?? null;
        if (! is_array($user)) {
            throw new InvalidPlatformPayload;
        }

        $username = is_string($user['username'] ?? null) ? $user['username'] : ($user['display_name'] ?? null);
        if (! is_string($username) || $username === '') {
            throw new InvalidPlatformPayload;
        }

        return new Destination(
            externalId: is_string($user['open_id'] ?? null) && $user['open_id'] !== '' ? $user['open_id'] : $openId,
            platform: SocialPlatform::TikTok,
            kind: ChannelKind::Profile,
            name: is_string($user['display_name'] ?? null) && $user['display_name'] !== '' ? $user['display_name'] : $username,
            handle: $username,
            avatarUrl: is_string($user['avatar_url'] ?? null) ? $user['avatar_url'] : null,
        );
    }

    /** @param array<string, mixed> $data */
    private function tokenSet(array $data, int $defaultLifetime, ?string $fallbackRefreshToken = null): TokenSet
    {
        $accessToken = $data['access_token'] ?? null;
        if (! is_string($accessToken) || $accessToken === '') {
            throw new InvalidPlatformPayload;
        }

        $accessLifetime = is_numeric($data['expires_in'] ?? null) ? (int) $data['expires_in'] : $defaultLifetime;

        $refreshExpiresAt = is_numeric($data['refresh_expires_in'] ?? null)
            ? CarbonImmutable::now()->addSeconds((int) $data['refresh_expires_in'])
            : null;

        return new TokenSet(
            $accessToken,
            is_string($data['refresh_token'] ?? null) ? $data['refresh_token'] : $fallbackRefreshToken,
            CarbonImmutable::now()->addSeconds($accessLifetime),
            $refreshExpiresAt,
        );
    }
}
