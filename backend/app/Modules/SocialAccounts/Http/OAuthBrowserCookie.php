<?php

namespace App\Modules\SocialAccounts\Http;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Ties an OAuth attempt to the browser that started it. The provider's
 * callback carries no session, so without this anyone could send their own
 * approval link to someone else and get that person's account connected to
 * their workspace.
 *
 * The value is random and only its hash is stored, so the cookie is left
 * unencrypted (bootstrap/app.php): the callback comes from the provider, not
 * the frontend, and Sanctum would not decrypt it. One value serves every
 * attempt the browser has open, so connecting from two tabs works.
 */
class OAuthBrowserCookie
{
    public const NAME = 'paytosocial_oauth_browser';

    private const MINUTES = 10;

    /** The browser's token, or a new one when it has none. */
    public static function tokenFor(Request $request): string
    {
        return self::read($request) ?? bin2hex(random_bytes(32));
    }

    public static function read(Request $request): ?string
    {
        $token = $request->cookies->get(self::NAME);

        return is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token) === 1 ? $token : null;
    }

    /** Lax, not strict: the provider's redirect back is a cross-site navigation. */
    public static function make(string $token): Cookie
    {
        return cookie(
            self::NAME,
            $token,
            self::MINUTES,
            domain: config('session.domain'),
            secure: (bool) config('session.secure'),
            httpOnly: true,
            sameSite: 'lax',
        );
    }
}
