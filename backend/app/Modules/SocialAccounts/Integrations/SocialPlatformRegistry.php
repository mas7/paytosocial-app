<?php

namespace App\Modules\SocialAccounts\Integrations;

use App\Modules\Publishing\Contracts\SocialPublisher;
use App\Modules\SocialAccounts\Contracts\ListsChannelOptions;
use App\Modules\SocialAccounts\Contracts\ListsDestinations;
use App\Modules\SocialAccounts\Contracts\RefreshesSocialTokens;
use App\Modules\SocialAccounts\Contracts\SocialOAuthProvider;
use App\Modules\SocialAccounts\Data\PlatformCapabilities;
use App\Modules\SocialAccounts\Enums\ConnectionProvider;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Exceptions\PermanentPlatformFailure;
use LogicException;

class SocialPlatformRegistry
{
    /** @var array<string, PlatformCapabilities> */
    private array $capabilities;

    /** @var array<string, SocialOAuthProvider> */
    private array $oauthProviders;

    /** @var array<string, RefreshesSocialTokens> */
    private array $refreshProviders;

    /** @var array<string, SocialPublisher> */
    private array $publisherProviders;

    /** @var array<string, ListsDestinations> */
    private array $destinationProviders;

    /** @var array<string, ListsChannelOptions> */
    private array $optionsProviders;

    /**
     * @param  array<string, PlatformCapabilities>|null  $capabilities
     * @param  array<string, SocialOAuthProvider>  $oauthProviders
     * @param  array<string, RefreshesSocialTokens>  $refreshProviders
     * @param  array<string, SocialPublisher>  $publisherProviders
     * @param  array<string, ListsDestinations>  $destinationProviders
     * @param  array<string, ListsChannelOptions>  $optionsProviders
     */
    public function __construct(
        ?array $capabilities = null,
        array $oauthProviders = [],
        array $refreshProviders = [],
        array $publisherProviders = [],
        array $destinationProviders = [],
        array $optionsProviders = [],
    ) {
        $this->capabilities = $capabilities ?? self::defaultCapabilities();
        $this->oauthProviders = $oauthProviders;
        $this->refreshProviders = $refreshProviders;
        $this->publisherProviders = $publisherProviders;
        $this->destinationProviders = $destinationProviders;
        $this->optionsProviders = $optionsProviders;
        $this->assertComplete();
    }

    /** @return list<PlatformCapabilities> */
    public function all(): array
    {
        return array_values($this->capabilities);
    }

    public function get(SocialPlatform $platform): PlatformCapabilities
    {
        return $this->capabilities[$platform->value]
            ?? throw new LogicException("Platform [{$platform->value}] is not registered.");
    }

    public function oauthProvider(SocialPlatform $platform, ?ConnectionProvider $route = null): SocialOAuthProvider
    {
        $key = self::integrationKey($platform, $route);
        $provider = $this->oauthProviders[$key] ?? null;
        if (! $provider instanceof SocialOAuthProvider && app()->bound("social.oauth.{$key}")) {
            $provider = app("social.oauth.{$key}");
        }

        if ($provider instanceof SocialOAuthProvider) {
            return $provider;
        }

        throw new PermanentPlatformFailure;
    }

    public function refreshProvider(SocialPlatform $platform, ?ConnectionProvider $route = null): RefreshesSocialTokens
    {
        $key = self::integrationKey($platform, $route);
        $provider = $this->refreshProviders[$key] ?? null;
        if (! $provider instanceof RefreshesSocialTokens && app()->bound("social.refresh.{$key}")) {
            $provider = app("social.refresh.{$key}");
        }

        if ($provider instanceof RefreshesSocialTokens) {
            return $provider;
        }

        throw new PermanentPlatformFailure;
    }

    public function publisherProvider(SocialPlatform $platform): SocialPublisher
    {
        $provider = $this->publisherProviders[$platform->value] ?? null;
        if (! $provider instanceof SocialPublisher && app()->bound("social.publisher.{$platform->value}")) {
            $provider = app("social.publisher.{$platform->value}");
        }

        if ($provider instanceof SocialPublisher) {
            return $provider;
        }

        throw new PermanentPlatformFailure;
    }

    public function destinationsProvider(SocialPlatform $platform, ?ConnectionProvider $route = null): ListsDestinations
    {
        $key = self::integrationKey($platform, $route);
        $provider = $this->destinationProviders[$key] ?? null;
        if (! $provider instanceof ListsDestinations && app()->bound("social.destinations.{$key}")) {
            $provider = app("social.destinations.{$key}");
        }

        if ($provider instanceof ListsDestinations) {
            return $provider;
        }

        throw new PermanentPlatformFailure;
    }

    public function optionsProvider(SocialPlatform $platform): ListsChannelOptions
    {
        $provider = $this->optionsProviders[$platform->value] ?? null;
        if (! $provider instanceof ListsChannelOptions && app()->bound("social.options.{$platform->value}")) {
            $provider = app("social.options.{$platform->value}");
        }

        if ($provider instanceof ListsChannelOptions) {
            return $provider;
        }

        throw new PermanentPlatformFailure;
    }

    /**
     * Whether a login made through this provider can have its token renewed:
     * with a refresh token where its platform supports refresh, or with the
     * token itself (Instagram Login).
     */
    public function canRenewTokens(ConnectionProvider $provider): bool
    {
        return $provider->renewsWithAccessToken() || $this->get($provider->tokenPlatform())->supportsTokenRefresh;
    }

    /** Instagram Login has its own integration (key instagram_login); every other route uses its platform's. */
    private static function integrationKey(SocialPlatform $platform, ?ConnectionProvider $route): string
    {
        return $route === ConnectionProvider::InstagramLogin ? $route->value : $platform->value;
    }

    private function assertComplete(): void
    {
        $expected = array_map(
            static fn (SocialPlatform $platform): string => $platform->value,
            SocialPlatform::cases(),
        );
        $actual = array_keys($this->capabilities);
        sort($expected);
        sort($actual);

        if ($expected !== $actual) {
            throw new LogicException('Every supported social platform must have registered capabilities.');
        }

        foreach ($this->capabilities as $key => $capability) {
            if ($key !== $capability->platform->value) {
                throw new LogicException("Platform capability key [{$key}] does not match its platform.");
            }
        }
    }

    /** @return array<string, PlatformCapabilities> */
    private static function defaultCapabilities(): array
    {
        return [
            SocialPlatform::Twitter->value => new PlatformCapabilities(
                platform: SocialPlatform::Twitter,
                name: 'Twitter / X',
                icon: 'https://cdn.paytosocial.com/icons/twitter.svg',
                features: ['text', 'images', 'videos', 'threads', 'polls'],
                maxContentLength: 280,
                maxImages: 4,
                maxVideos: 1,
                status: 'active',
                notes: 'Supports Twitter Blue extended tweets (10,000 chars) with premium accounts',
            ),
            SocialPlatform::Facebook->value => new PlatformCapabilities(
                platform: SocialPlatform::Facebook,
                name: 'Facebook',
                icon: 'https://cdn.paytosocial.com/icons/facebook.svg',
                features: ['text', 'images', 'videos', 'links', 'events'],
                maxContentLength: 63206,
                maxImages: 10,
                maxVideos: 1,
                status: 'active',
                notes: 'Supports both personal profiles and business pages',
                supportsTokenRefresh: false,
            ),
            SocialPlatform::Instagram->value => new PlatformCapabilities(
                platform: SocialPlatform::Instagram,
                name: 'Instagram',
                icon: 'https://cdn.paytosocial.com/icons/instagram.svg',
                features: ['images', 'videos', 'reels', 'stories', 'carousel'],
                maxContentLength: 2200,
                maxImages: 10,
                maxVideos: 1,
                status: 'active',
                notes: 'Visual-first platform - images/videos required',
                supportsTokenRefresh: false,
            ),
            SocialPlatform::LinkedIn->value => new PlatformCapabilities(
                platform: SocialPlatform::LinkedIn,
                name: 'LinkedIn',
                icon: 'https://cdn.paytosocial.com/icons/linkedin.svg',
                features: ['text', 'images', 'videos', 'articles', 'documents'],
                maxContentLength: 3000,
                maxImages: 9,
                maxVideos: 1,
                status: 'active',
                notes: 'Professional network - best for B2B content',
            ),
            SocialPlatform::YouTube->value => new PlatformCapabilities(
                platform: SocialPlatform::YouTube,
                name: 'YouTube',
                icon: 'https://cdn.paytosocial.com/icons/youtube.svg',
                features: ['videos', 'shorts', 'community_posts'],
                maxContentLength: 5000,
                maxImages: 0,
                maxVideos: 1,
                status: 'active',
                notes: 'Video platform - requires video file upload',
            ),
            SocialPlatform::TikTok->value => new PlatformCapabilities(
                platform: SocialPlatform::TikTok,
                name: 'TikTok',
                icon: 'https://cdn.paytosocial.com/icons/tiktok.svg',
                features: ['videos', 'sounds', 'effects'],
                maxContentLength: 2200,
                maxImages: 0,
                maxVideos: 1,
                status: 'active',
                notes: 'Short-form video platform - video required',
            ),
            SocialPlatform::Pinterest->value => new PlatformCapabilities(
                platform: SocialPlatform::Pinterest,
                name: 'Pinterest',
                icon: 'https://cdn.paytosocial.com/icons/pinterest.svg',
                features: ['pins', 'images', 'links', 'boards'],
                maxContentLength: 500,
                maxImages: 1,
                maxVideos: 1,
                status: 'active',
                notes: 'Visual discovery platform - image required',
            ),
            SocialPlatform::Snapchat->value => new PlatformCapabilities(
                platform: SocialPlatform::Snapchat,
                name: 'Snapchat',
                icon: 'https://cdn.paytosocial.com/icons/snapchat.svg',
                features: ['stories', 'snaps', 'spotlight'],
                maxContentLength: 250,
                maxImages: 1,
                maxVideos: 1,
                status: 'disabled',
                notes: 'Publishing is unavailable until the production Snapchat flow is approved.',
                supportsOAuth: false,
                supportsTokenRefresh: false,
                supportsPublishing: false,
            ),
            SocialPlatform::Threads->value => new PlatformCapabilities(
                platform: SocialPlatform::Threads,
                name: 'Threads',
                icon: 'https://cdn.paytosocial.com/icons/threads.svg',
                features: ['text', 'images', 'threads'],
                maxContentLength: 500,
                maxImages: 10,
                maxVideos: 1,
                status: 'active',
                notes: "Meta's text-based conversation platform",
            ),
        ];
    }
}
