<?php

namespace App\Modules\SocialAccounts\Enums;

/**
 * The login route a connection was made through. One login can yield
 * channels on more than one platform: a Facebook login reaches Facebook
 * Pages and the Instagram business accounts linked to them.
 */
enum ConnectionProvider: string
{
    case FacebookLogin = 'facebook_login';
    case InstagramLogin = 'instagram_login';
    case LinkedIn = 'linkedin';
    case Google = 'google';
    case Pinterest = 'pinterest';
    case TikTok = 'tiktok';
    case X = 'x';
    case Threads = 'threads';

    /**
     * The provider an OAuth connect for this platform goes through, or null
     * when the platform has none. A route picks one of the platform's other
     * routes (Instagram Login for Instagram); a route the platform does not
     * offer gives null.
     */
    public static function forPlatform(SocialPlatform $platform, ?self $route = null): ?self
    {
        if ($route !== null) {
            return in_array($route, self::routesFor($platform), true) ? $route : null;
        }

        return match ($platform) {
            SocialPlatform::Facebook, SocialPlatform::Instagram => self::FacebookLogin,
            SocialPlatform::LinkedIn => self::LinkedIn,
            SocialPlatform::YouTube => self::Google,
            SocialPlatform::Pinterest => self::Pinterest,
            SocialPlatform::TikTok => self::TikTok,
            SocialPlatform::Twitter => self::X,
            SocialPlatform::Threads => self::Threads,
            SocialPlatform::Snapchat => null,
        };
    }

    /** @return list<self> the login routes a platform can be connected through, its default first */
    public static function routesFor(SocialPlatform $platform): array
    {
        if ($platform === SocialPlatform::Instagram) {
            return [self::FacebookLogin, self::InstagramLogin];
        }

        $default = self::forPlatform($platform);

        return $default === null ? [] : [$default];
    }

    /** @return list<SocialPlatform> the platforms this login can yield channels on */
    public function platforms(): array
    {
        return match ($this) {
            self::FacebookLogin => [SocialPlatform::Facebook, SocialPlatform::Instagram],
            self::InstagramLogin => [SocialPlatform::Instagram],
            self::LinkedIn => [SocialPlatform::LinkedIn],
            self::Google => [SocialPlatform::YouTube],
            self::Pinterest => [SocialPlatform::Pinterest],
            self::TikTok => [SocialPlatform::TikTok],
            self::X => [SocialPlatform::Twitter],
            self::Threads => [SocialPlatform::Threads],
        };
    }

    /** The platform whose integration refreshes this login's token. */
    public function tokenPlatform(): SocialPlatform
    {
        return $this->platforms()[0];
    }

    public function yields(SocialPlatform $platform): bool
    {
        return in_array($platform, $this->platforms(), true);
    }

    /**
     * Instagram Login has no refresh token: its long-lived token is renewed
     * with the token itself while it is still valid.
     */
    public function renewsWithAccessToken(): bool
    {
        return $this === self::InstagramLogin;
    }

    /** Logins that can reach several destinations go to the pick screen instead of adding one channel straight away. */
    public function offersPick(): bool
    {
        return $this === self::FacebookLogin || $this === self::LinkedIn;
    }
}
