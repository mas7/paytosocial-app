<?php

namespace Tests\Support;

use App\Modules\SocialAccounts\Http\OAuthBrowserCookie;
use Tests\TestCase;

/** One browser for a whole test: attempts begun with TOKEN can be finished by its requests. */
class OAuthBrowser
{
    public const TOKEN = 'a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0a0';

    public static function use(TestCase $test): void
    {
        $test->withCredentials()->withUnencryptedCookie(OAuthBrowserCookie::NAME, self::TOKEN);
    }
}
