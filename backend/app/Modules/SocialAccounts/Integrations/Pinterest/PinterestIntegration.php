<?php

namespace App\Modules\SocialAccounts\Integrations\Pinterest;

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
use App\Modules\SocialAccounts\Integrations\Support\GrantedScopes;
use App\Modules\SocialAccounts\Integrations\Support\ProviderHttp;
use App\Modules\SocialAccounts\Models\SocialOAuthAttempt;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/** Exchanges Pinterest OAuth codes, rotates tokens, lists boards and their sections, and publishes image Pins to the chosen board. */
final class PinterestIntegration implements ListsChannelOptions, ListsDestinations, RefreshesSocialTokens, SocialOAuthProvider, SocialPublisher
{
    public const SCOPES = ['boards:read', 'boards:write', 'pins:read', 'pins:write', 'user_accounts:read'];

    private const PAGE_SIZE = 250;

    private const MAX_PAGES = 10;

    public function authorizationUrl(SocialOAuthAttempt $attempt): string
    {
        $config = config('services.social.pinterest', []);

        return 'https://www.pinterest.com/oauth/?'.http_build_query([
            'client_id' => $config['app_id'] ?? '',
            'redirect_uri' => $config['redirect_uri'] ?? '',
            'response_type' => 'code',
            'scope' => implode(' ', self::SCOPES),
            'state' => $attempt->rawState(),
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function exchangeCode(string $code, SocialOAuthAttempt $attempt): ConnectedLogin
    {
        $config = config('services.social.pinterest', []);
        $tokens = ProviderHttp::postForm($this->apiBase().'/v5/oauth/token', [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $config['redirect_uri'] ?? '',
        ], [
            'Authorization' => 'Basic '.base64_encode(($config['app_id'] ?? '').':'.($config['app_secret'] ?? '')),
        ]);
        $tokenSet = $this->tokenSet($tokens, 2592000);
        $profile = $this->profile($tokenSet->accessToken());

        return new ConnectedLogin(
            provider: ConnectionProvider::Pinterest,
            remoteUserId: $profile->externalId,
            name: $profile->name,
            avatarUrl: $profile->avatarUrl,
            scopes: GrantedScopes::from($tokens, self::SCOPES),
            tokens: $tokenSet,
        );
    }

    /** A Pinterest login publishes to its own account; boards are chosen per post. */
    public function destinations(ConnectionCredentials $credentials): array
    {
        return [$this->profile($credentials->tokens()->accessToken())];
    }

    public function refresh(TokenSet $tokens): TokenSet
    {
        $config = config('services.social.pinterest', []);
        $response = ProviderHttp::postForm($this->apiBase().'/v5/oauth/token', [
            'grant_type' => 'refresh_token',
            'refresh_token' => $tokens->refreshToken() ?? '',
        ], [
            'Authorization' => 'Basic '.base64_encode(($config['app_id'] ?? '').':'.($config['app_secret'] ?? '')),
        ]);

        return $this->tokenSet($response, 2592000, $tokens->refreshToken());
    }

    public function publish(PublishingChannel $channel, PublishPayload $payload, string $idempotencyKey): PublishResult
    {
        $imageUrl = $payload->mediaUrls[0] ?? null;
        if ($imageUrl === null || str_contains(strtolower($imageUrl), '.mp4')) {
            throw new InvalidPublishRequest('Pinterest pins need an image.');
        }

        $settings = $payload->platformSettings ?? [];
        $boardId = $settings['board_id'] ?? null;
        if (! is_string($boardId) || $boardId === '') {
            throw new InvalidPublishRequest('Choose a Pinterest board for this pin.');
        }

        $sectionId = $settings['board_section_id'] ?? null;
        $response = ProviderHttp::postJson($this->apiBase().'/v5/pins', [
            'board_id' => $boardId,
            ...(is_string($sectionId) && $sectionId !== '' ? ['board_section_id' => $sectionId] : []),
            'title' => substr($payload->content, 0, 100),
            'description' => substr($payload->content, 0, 500),
            'media_source' => ['source_type' => 'image_url', 'url' => $imageUrl],
        ], [
            'Authorization' => 'Bearer '.$channel->accessToken(),
        ]);
        $postId = $response['id'] ?? null;
        if (! is_string($postId) || $postId === '') {
            throw new InvalidPlatformPayload;
        }

        return new PublishResult($postId, is_string($response['link'] ?? null) ? $response['link'] : 'https://www.pinterest.com/pin/'.$postId.'/');
    }

    /** Boards, or the sections of one board (params: board_id), read live from every page Pinterest returns. */
    public function options(PublishingChannel $channel, string $name, array $params): ChannelOptions
    {
        return match ($name) {
            'boards' => ChannelOptions::listing($name, $this->pagedItems('/v5/boards', $channel), 'This Pinterest account has no boards yet. Create one on Pinterest first.'),
            'sections' => ChannelOptions::listing($name, $this->pagedItems('/v5/boards/'.rawurlencode($params['board_id'] ?? '').'/sections', $channel), 'This board has no sections.'),
            default => throw new InvalidArgumentException("Pinterest has no [{$name}] option."),
        };
    }

    /**
     * Follows Pinterest's bookmark through at most ten pages of 250.
     *
     * @return list<array{value: string, label: string}>
     */
    private function pagedItems(string $path, PublishingChannel $channel): array
    {
        $items = [];
        $bookmark = null;

        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $query = http_build_query(['page_size' => self::PAGE_SIZE, ...($bookmark === null ? [] : ['bookmark' => $bookmark])], '', '&', PHP_QUERY_RFC3986);
            $response = ProviderHttp::get($this->apiBase().$path.'?'.$query, ['Authorization' => 'Bearer '.$channel->accessToken()]);

            foreach (is_array($response['items'] ?? null) ? $response['items'] : [] as $item) {
                $id = is_array($item) ? ($item['id'] ?? null) : null;

                if (is_string($id) && $id !== '') {
                    $items[] = ['value' => $id, 'label' => is_string($item['name'] ?? null) && $item['name'] !== '' ? $item['name'] : $id];
                }
            }

            $bookmark = is_string($response['bookmark'] ?? null) && $response['bookmark'] !== '' ? $response['bookmark'] : null;

            if ($bookmark === null) {
                break;
            }
        }

        return $items;
    }

    private function profile(string $accessToken): Destination
    {
        $profile = ProviderHttp::get($this->apiBase().'/v5/user_account', ['Authorization' => 'Bearer '.$accessToken]);
        $username = $profile['username'] ?? null;
        if (! is_string($username) || $username === '') {
            throw new InvalidPlatformPayload;
        }

        return new Destination(
            externalId: is_string($profile['id'] ?? null) && $profile['id'] !== '' ? $profile['id'] : $username,
            platform: SocialPlatform::Pinterest,
            kind: ChannelKind::Profile,
            name: is_string($profile['business_name'] ?? null) && $profile['business_name'] !== '' ? $profile['business_name'] : $username,
            handle: $username,
            avatarUrl: is_string($profile['profile_image'] ?? null) ? $profile['profile_image'] : null,
        );
    }

    private function apiBase(): string
    {
        $useSandbox = config('services.social.pinterest.use_sandbox', false);

        return ($useSandbox === true || $useSandbox === 'true')
            ? 'https://api-sandbox.pinterest.com'
            : 'https://api.pinterest.com';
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
