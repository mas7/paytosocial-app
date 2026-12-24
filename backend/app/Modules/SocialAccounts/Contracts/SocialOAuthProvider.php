<?php

namespace App\Modules\SocialAccounts\Contracts;

use App\Modules\SocialAccounts\Data\ConnectedLogin;
use App\Modules\SocialAccounts\Models\SocialOAuthAttempt;

interface SocialOAuthProvider
{
    public function authorizationUrl(SocialOAuthAttempt $attempt): string;

    /** Exchanges the authorization code for the login: who signed in and their tokens. */
    public function exchangeCode(string $code, SocialOAuthAttempt $attempt): ConnectedLogin;
}
