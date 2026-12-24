<?php

namespace App\Modules\SocialAccounts\Integrations\Instagram;

use App\Exceptions\DomainException;
use App\Modules\Publishing\Contracts\SocialPublisher;
use App\Modules\Publishing\Data\PublishPayload;
use App\Modules\Publishing\Data\PublishResult;
use App\Modules\SocialAccounts\Contracts\ListsChannelOptions;
use App\Modules\SocialAccounts\Contracts\ListsPartialDestinations;
use App\Modules\SocialAccounts\Contracts\SocialOAuthProvider;
use App\Modules\SocialAccounts\Data\ChannelOptions;
use App\Modules\SocialAccounts\Data\ConnectedLogin;
use App\Modules\SocialAccounts\Data\ConnectionCredentials;
use App\Modules\SocialAccounts\Data\Destination;
use App\Modules\SocialAccounts\Data\DestinationListing;
use App\Modules\SocialAccounts\Data\PublishingChannel;
use App\Modules\SocialAccounts\Enums\ChannelKind;
use App\Modules\SocialAccounts\Enums\ConnectionProvider;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Exceptions\InvalidPlatformPayload;
use App\Modules\SocialAccounts\Exceptions\InvalidPublishRequest;
use App\Modules\SocialAccounts\Exceptions\TemporaryPlatformFailure;
use App\Modules\SocialAccounts\Integrations\Facebook\FacebookPages;
use App\Modules\SocialAccounts\Integrations\Facebook\MetaLogin;
use App\Modules\SocialAccounts\Integrations\Support\BeforePublication;
use App\Modules\SocialAccounts\Integrations\Support\ProviderHttp;
use App\Modules\SocialAccounts\Models\SocialOAuthAttempt;
use Illuminate\Support\Sleep;
use InvalidArgumentException;

/**
 * Lists the Instagram business accounts a Facebook login reaches, and
 * publishes media containers as a post, Reel or Story to any Instagram
 * channel: through graph.facebook.com for accounts reached through a Facebook
 * Page, through graph.instagram.com for accounts connected with Instagram Login.
 */
final class InstagramIntegration implements ListsChannelOptions, ListsPartialDestinations, SocialOAuthProvider, SocialPublisher
{
    public const SCOPES = ['instagram_basic', 'instagram_content_publish', 'pages_show_list', 'pages_read_engagement', 'business_management'];

    /** @var array<string, string> what a post can go up as, with post the default */
    public const POST_TYPES = ['post' => 'Post', 'reel' => 'Reel', 'story' => 'Story'];

    private const CONTAINER_STATUS_CHECKS = 10;

    private const CONTAINER_STATUS_INTERVAL_SECONDS = 5;

    /** Creating a container downloads the media before Graph answers, and a first fetch from a new host can take over 15 seconds. */
    private const CONTAINER_CREATE_TIMEOUT_SECONDS = 60;

    public function authorizationUrl(SocialOAuthAttempt $attempt): string
    {
        $config = config('services.social.instagram', []);

        return 'https://www.facebook.com/v21.0/dialog/oauth?'.http_build_query([
            'client_id' => $config['app_id'] ?? '',
            'redirect_uri' => $config['redirect_uri'] ?? '',
            'state' => $attempt->rawState(),
            'scope' => implode(' ', self::SCOPES),
            'response_type' => 'code',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function exchangeCode(string $code, SocialOAuthAttempt $attempt): ConnectedLogin
    {
        return MetaLogin::exchange($code, config('services.social.instagram', []), self::SCOPES);
    }

    /** The Instagram business account linked to each Page the login reaches, published to with that Page's token. */
    public function destinations(ConnectionCredentials $credentials): array
    {
        return $this->destinationListing($credentials)->destinations;
    }

    /** Incomplete when FacebookPages could not read every Page (Business Manager failed, or the request cap was reached). */
    public function destinationListing(ConnectionCredentials $credentials): DestinationListing
    {
        $listing = FacebookPages::listing($credentials->tokens()->accessToken());
        $destinations = [];

        foreach ($listing['pages'] as $page) {
            $account = is_array($page['instagram_business_account'] ?? null) ? $page['instagram_business_account'] : null;
            $id = $account['id'] ?? null;
            $username = $account['username'] ?? null;

            if (! is_string($id) || $id === '' || ! is_string($username) || $username === '') {
                continue;
            }

            $pageToken = is_string($page['access_token'] ?? null) && $page['access_token'] !== '' ? $page['access_token'] : null;

            $destinations[] = new Destination(
                externalId: $id,
                platform: SocialPlatform::Instagram,
                kind: ChannelKind::BusinessAccount,
                name: is_string($account['name'] ?? null) && $account['name'] !== '' ? $account['name'] : $username,
                handle: $username,
                avatarUrl: is_string($account['profile_picture_url'] ?? null) ? $account['profile_picture_url'] : null,
                canPublish: $pageToken !== null,
                reason: $pageToken !== null ? null : 'You need access to the Facebook Page linked to this account',
                accessToken: $pageToken,
            );
        }

        return new DestinationListing($destinations, $listing['complete']);
    }

    /** Post, Reel or Story: the same fixed list whichever login route the channel came through. */
    public function options(PublishingChannel $channel, string $name, array $params): ChannelOptions
    {
        if ($name !== 'post_types') {
            throw new InvalidArgumentException("Instagram has no [{$name}] option.");
        }

        return new ChannelOptions($name, true, null, array_map(
            fn (string $value, string $label): array => ['value' => $value, 'label' => $label],
            array_keys(self::POST_TYPES),
            array_values(self::POST_TYPES),
        ));
    }

    public function publish(PublishingChannel $channel, PublishPayload $payload, string $idempotencyKey): PublishResult
    {
        $postType = $this->postType($payload);
        $this->ensureMediaFits($postType, $payload->mediaUrls);

        $token = $channel->accessToken();

        $containerId = BeforePublication::run(function () use ($channel, $payload, $postType, $token): string {
            $containerId = match (true) {
                $postType === 'story' => $this->createContainer($channel, $this->storyFields($payload->mediaUrls[0]), $token),
                $postType === 'reel' => $this->createContainer($channel, ['media_type' => 'REELS', 'video_url' => $payload->mediaUrls[0], 'caption' => $payload->content], $token),
                $this->isCarousel($payload) => $this->createCarouselContainer($channel, $payload, $token),
                default => $this->createContainer($channel, $this->mediaFields($payload->mediaUrls[0], false) + ['caption' => $payload->content], $token),
            };

            $this->waitUntilContainerIsReady($channel, $containerId, $token);

            return $containerId;
        });

        $published = ProviderHttp::postForm(
            $this->mediaEndpoint($channel).'_publish',
            ['creation_id' => $containerId],
            ['Authorization' => 'Bearer '.$token],
        );

        $postId = $published['id'] ?? null;

        if (! is_string($postId) || $postId === '') {
            throw new InvalidPlatformPayload;
        }

        return new PublishResult($postId, $this->permalink($channel, $postId, $token) ?? 'https://www.instagram.com/p/'.$postId.'/');
    }

    /** The chosen post type; posts without one go up as a post (images, a carousel, or a single video as a Reel). */
    private function postType(PublishPayload $payload): string
    {
        $postType = $payload->platformSettings['post_type'] ?? 'post';

        if (! is_string($postType) || ! array_key_exists($postType, self::POST_TYPES)) {
            throw new InvalidPublishRequest('Instagram posts go up as a post, a Reel or a Story.');
        }

        return $postType;
    }

    /** @param list<string> $mediaUrls */
    private function ensureMediaFits(string $postType, array $mediaUrls): void
    {
        if ($mediaUrls === []) {
            throw new InvalidPublishRequest('Instagram posts need at least one image or video.');
        }

        if ($postType === 'reel' && (count($mediaUrls) !== 1 || ! $this->isVideo($mediaUrls[0]))) {
            throw new InvalidPublishRequest('An Instagram Reel needs exactly one video.');
        }

        if ($postType === 'story' && count($mediaUrls) !== 1) {
            throw new InvalidPublishRequest('An Instagram Story needs exactly one image or video.');
        }
    }

    /**
     * Stories carry no caption.
     *
     * @return array<string, string>
     */
    private function storyFields(string $mediaUrl): array
    {
        return ['media_type' => 'STORIES', ...($this->isVideo($mediaUrl) ? ['video_url' => $mediaUrl] : ['image_url' => $mediaUrl])];
    }

    /**
     * Carousels need one finished container per item before the parent container
     * can reference them by a comma-separated list of container IDs.
     */
    private function createCarouselContainer(PublishingChannel $channel, PublishPayload $payload, string $token): string
    {
        $childIds = [];

        foreach ($payload->mediaUrls as $mediaUrl) {
            $childId = $this->createContainer($channel, $this->mediaFields($mediaUrl, true) + ['is_carousel_item' => 'true'], $token);

            $this->waitUntilContainerIsReady($channel, $childId, $token);

            $childIds[] = $childId;
        }

        return $this->createContainer($channel, [
            'media_type' => 'CAROUSEL',
            'children' => implode(',', $childIds),
            'caption' => $payload->content,
        ], $token);
    }

    /** @param array<string, string> $fields */
    private function createContainer(PublishingChannel $channel, array $fields, string $token): string
    {
        $container = ProviderHttp::postForm(
            $this->mediaEndpoint($channel),
            $fields,
            ['Authorization' => 'Bearer '.$token],
            self::CONTAINER_CREATE_TIMEOUT_SECONDS,
        );

        $containerId = $container['id'] ?? null;

        if (! is_string($containerId) || $containerId === '') {
            throw new InvalidPlatformPayload;
        }

        return $containerId;
    }

    /**
     * Meta processes containers asynchronously; video containers in particular
     * cannot be published until their status becomes FINISHED.
     */
    private function waitUntilContainerIsReady(PublishingChannel $channel, string $containerId, string $token): void
    {
        for ($check = 1; $check <= self::CONTAINER_STATUS_CHECKS; $check++) {
            $status = ProviderHttp::get(
                $this->graph($channel).'/'.$containerId.'?fields=status_code',
                ['Authorization' => 'Bearer '.$token],
            )['status_code'] ?? null;

            if ($status === 'FINISHED') {
                return;
            }

            if ($status === 'ERROR' || $status === 'EXPIRED') {
                throw new InvalidPlatformPayload;
            }

            Sleep::for(self::CONTAINER_STATUS_INTERVAL_SECONDS)->seconds();
        }

        throw new TemporaryPlatformFailure;
    }

    /** @return array<string, string> */
    private function mediaFields(string $mediaUrl, bool $isCarouselItem): array
    {
        if (! $this->isVideo($mediaUrl)) {
            return ['image_url' => $mediaUrl];
        }

        return [
            'media_type' => $isCarouselItem ? 'VIDEO' : 'REELS',
            'video_url' => $mediaUrl,
        ];
    }

    private function isCarousel(PublishPayload $payload): bool
    {
        return count($payload->mediaUrls) > 1;
    }

    private function isVideo(string $mediaUrl): bool
    {
        return str_contains(strtolower($mediaUrl), '.mp4');
    }

    private function mediaEndpoint(PublishingChannel $channel): string
    {
        return $this->graph($channel).'/'.rawurlencode($channel->externalId).'/media';
    }

    /** Accounts connected with Instagram Login are published to through graph.instagram.com, others through their Facebook Page. */
    private function graph(PublishingChannel $channel): string
    {
        return $channel->route === ConnectionProvider::InstagramLogin
            ? 'https://graph.instagram.com/v21.0'
            : 'https://graph.facebook.com/v21.0';
    }

    private function permalink(PublishingChannel $channel, string $postId, string $token): ?string
    {
        try {
            $details = ProviderHttp::get(
                $this->graph($channel).'/'.$postId.'?fields=permalink',
                ['Authorization' => 'Bearer '.$token],
            );
        } catch (DomainException) {
            return null;
        }

        return is_string($details['permalink'] ?? null) ? $details['permalink'] : null;
    }
}
