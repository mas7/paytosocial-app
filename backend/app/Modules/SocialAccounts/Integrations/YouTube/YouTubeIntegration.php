<?php

namespace App\Modules\SocialAccounts\Integrations\YouTube;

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
use App\Modules\SocialAccounts\Exceptions\MediaUnavailable;
use App\Modules\SocialAccounts\Exceptions\PermanentPlatformFailure;
use App\Modules\SocialAccounts\Integrations\Support\BeforePublication;
use App\Modules\SocialAccounts\Integrations\Support\GrantedScopes;
use App\Modules\SocialAccounts\Integrations\Support\ProviderHttp;
use App\Modules\SocialAccounts\Integrations\Support\TemporaryMedia;
use App\Modules\SocialAccounts\Models\SocialOAuthAttempt;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use InvalidArgumentException;

/** Exchanges Google OAuth codes, rotates YouTube tokens, and uploads videos in resumable chunks with the chosen privacy. */
final class YouTubeIntegration implements ListsChannelOptions, ListsDestinations, RefreshesSocialTokens, SocialOAuthProvider, SocialPublisher
{
    public const SCOPES = ['openid', 'email', 'profile', 'https://www.googleapis.com/auth/youtube.upload'];

    /** @var array<string, string> the privacy statuses a video can be uploaded with, public first as the default */
    public const PRIVACY = ['public' => 'Public', 'unlisted' => 'Unlisted', 'private' => 'Private'];

    /** @param int $chunkSize Must be a multiple of 256 KiB, as YouTube requires for every chunk but the last. */
    public function __construct(private int $chunkSize = 8 * 1024 * 1024) {}

    public function authorizationUrl(SocialOAuthAttempt $attempt): string
    {
        $config = config('services.social.youtube', []);

        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => $config['client_id'] ?? '',
            'redirect_uri' => $config['redirect_uri'] ?? '',
            'response_type' => 'code',
            'scope' => implode(' ', self::SCOPES),
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $attempt->rawState(),
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function exchangeCode(string $code, SocialOAuthAttempt $attempt): ConnectedLogin
    {
        $config = config('services.social.youtube', []);
        $tokens = ProviderHttp::postForm('https://oauth2.googleapis.com/token', [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $config['redirect_uri'] ?? '',
            'client_id' => $config['client_id'] ?? '',
            'client_secret' => $config['client_secret'] ?? '',
        ]);
        $tokenSet = $this->tokenSet($tokens, 3600);
        $user = ProviderHttp::get('https://www.googleapis.com/oauth2/v2/userinfo', ['Authorization' => 'Bearer '.$tokenSet->accessToken()]);
        $id = $user['id'] ?? null;
        $name = is_string($user['name'] ?? null) && $user['name'] !== '' ? $user['name'] : ($user['email'] ?? null);
        if (! is_string($id) || ! is_string($name) || $id === '' || $name === '') {
            throw new InvalidPlatformPayload;
        }

        return new ConnectedLogin(
            provider: ConnectionProvider::Google,
            remoteUserId: $id,
            name: $name,
            avatarUrl: is_string($user['picture'] ?? null) ? $user['picture'] : null,
            scopes: GrantedScopes::from($tokens, self::SCOPES),
            tokens: $tokenSet,
        );
    }

    /** The YouTube channel chosen on Google's consent screen (one per login). */
    public function destinations(ConnectionCredentials $credentials): array
    {
        $channels = ProviderHttp::get(
            'https://youtube.googleapis.com/youtube/v3/channels?part=snippet&mine=true',
            ['Authorization' => 'Bearer '.$credentials->tokens()->accessToken()],
        );
        $destinations = [];

        foreach (is_array($channels['items'] ?? null) ? $channels['items'] : [] as $channel) {
            $id = is_array($channel) ? ($channel['id'] ?? null) : null;
            $title = is_array($channel) ? ($channel['snippet']['title'] ?? null) : null;

            if (! is_string($id) || ! is_string($title) || $id === '' || $title === '') {
                continue;
            }

            $destinations[] = new Destination(
                externalId: $id,
                platform: SocialPlatform::YouTube,
                kind: ChannelKind::Channel,
                name: $title,
                handle: is_string($channel['snippet']['customUrl'] ?? null) ? $channel['snippet']['customUrl'] : null,
                avatarUrl: is_string($channel['snippet']['thumbnails']['default']['url'] ?? null) ? $channel['snippet']['thumbnails']['default']['url'] : null,
            );
        }

        return $destinations;
    }

    public function refresh(TokenSet $tokens): TokenSet
    {
        $config = config('services.social.youtube', []);
        $response = ProviderHttp::postForm('https://oauth2.googleapis.com/token', [
            'grant_type' => 'refresh_token',
            'refresh_token' => $tokens->refreshToken() ?? '',
            'client_id' => $config['client_id'] ?? '',
            'client_secret' => $config['client_secret'] ?? '',
        ]);

        return $this->tokenSet($response, 3600, $tokens->refreshToken());
    }

    /** YouTube's per-post option is the video's privacy, a fixed list. */
    public function options(PublishingChannel $channel, string $name, array $params): ChannelOptions
    {
        if ($name !== 'privacy') {
            throw new InvalidArgumentException("YouTube has no [{$name}] option.");
        }

        return new ChannelOptions($name, true, null, array_map(
            fn (string $value, string $label): array => ['value' => $value, 'label' => $label],
            array_keys(self::PRIVACY),
            array_values(self::PRIVACY),
        ));
    }

    public function publish(PublishingChannel $channel, PublishPayload $payload, string $idempotencyKey): PublishResult
    {
        $mediaUrl = $payload->mediaUrls[0] ?? throw new InvalidPublishRequest('YouTube posts need a video.');
        $settings = $payload->platformSettings ?? [];
        $privacy = is_string($settings['privacy'] ?? null) ? $settings['privacy'] : 'public';

        if (! array_key_exists($privacy, self::PRIVACY)) {
            throw new InvalidPublishRequest('YouTube privacy must be public, private, or unlisted.');
        }

        $token = $channel->accessToken();

        return TemporaryMedia::download($mediaUrl, function (TemporaryMedia $video) use ($token, $payload, $privacy): PublishResult {
            if (str_starts_with($video->contentType, 'image/')) {
                throw new InvalidPublishRequest('YouTube posts need a video.');
            }

            $contentType = str_starts_with($video->contentType, 'video/') ? $video->contentType : 'application/octet-stream';
            $session = BeforePublication::run(fn (): string => $this->startSession($token, $payload, $privacy, $video, $contentType));
            $videoId = $this->uploadChunks($session, $token, $video, $contentType);

            return new PublishResult($videoId, 'https://www.youtube.com/watch?v='.$videoId);
        });
    }

    private function startSession(string $token, PublishPayload $payload, string $privacy, TemporaryMedia $video, string $contentType): string
    {
        $init = ProviderHttp::postJsonResponse('https://www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&part=snippet,status', [
            'snippet' => [
                'title' => substr($payload->content, 0, 100),
                'description' => substr($payload->content, 0, 5000),
                'categoryId' => '22',
            ],
            'status' => ['privacyStatus' => $privacy],
        ], [
            'Authorization' => 'Bearer '.$token,
            'Content-Type' => 'application/json; charset=UTF-8',
            'X-Upload-Content-Length' => (string) $video->size,
            'X-Upload-Content-Type' => $contentType,
        ]);
        ProviderHttp::ensureSuccessful($init);

        return ProviderHttp::header($init, 'Location') ?? throw new InvalidPlatformPayload;
    }

    /**
     * YouTube answers 308 until it has every byte, then returns the video.
     * The video only exists once the last chunk arrives, so only that chunk
     * can leave the outcome unknown.
     */
    private function uploadChunks(string $session, string $token, TemporaryMedia $video, string $contentType): string
    {
        $offset = 0;

        foreach ($video->chunks($this->chunkSize) as $chunk) {
            $end = $offset + strlen($chunk) - 1;
            $send = fn (): Response => ProviderHttp::upload('PUT', $session, $chunk, [
                'Authorization' => 'Bearer '.$token,
                'Content-Type' => $contentType,
                'Content-Range' => "bytes {$offset}-{$end}/{$video->size}",
            ]);
            $offset = $end + 1;

            if ($offset < $video->size) {
                BeforePublication::run(fn () => $this->ensureResumeIncomplete($send()));

                continue;
            }

            $response = $send();

            if ($response->status() === 308) {
                throw new PermanentPlatformFailure('YouTube did not receive the whole video.');
            }

            $videoId = ProviderHttp::json($response)['id'] ?? null;

            return is_string($videoId) && $videoId !== '' ? $videoId : throw new InvalidPlatformPayload;
        }

        throw new MediaUnavailable;
    }

    private function ensureResumeIncomplete(Response $response): void
    {
        ProviderHttp::ensureSuccessful($response);

        if ($response->status() !== 308) {
            throw new InvalidPlatformPayload;
        }
    }

    /** @param array<string, mixed> $data */
    private function tokenSet(array $data, int $defaultLifetime, ?string $fallbackRefreshToken = null): TokenSet
    {
        $accessToken = $data['access_token'] ?? null;
        if (! is_string($accessToken) || $accessToken === '') {
            throw new InvalidPlatformPayload;
        }

        return new TokenSet(
            $accessToken,
            is_string($data['refresh_token'] ?? null) ? $data['refresh_token'] : $fallbackRefreshToken,
            CarbonImmutable::now()->addSeconds(is_numeric($data['expires_in'] ?? null) ? (int) $data['expires_in'] : $defaultLifetime),
            null,
        );
    }
}
