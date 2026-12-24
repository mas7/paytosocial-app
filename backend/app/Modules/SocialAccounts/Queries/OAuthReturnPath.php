<?php

namespace App\Modules\SocialAccounts\Queries;

use App\Modules\SocialAccounts\Models\SocialOAuthAttempt;

/**
 * The frontend path an OAuth attempt asked to return to, found by its raw
 * state whether or not the attempt was already used. An unknown state goes
 * back to the accounts page.
 */
class OAuthReturnPath
{
    public function execute(string $state): string
    {
        $returnUrl = SocialOAuthAttempt::query()
            ->where('state_hash', hash('sha256', $state))
            ->value('return_url');

        return is_string($returnUrl) && $returnUrl !== '' ? $returnUrl : '/dashboard/accounts';
    }
}
