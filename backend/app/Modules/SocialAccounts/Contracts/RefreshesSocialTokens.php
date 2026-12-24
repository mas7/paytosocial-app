<?php

namespace App\Modules\SocialAccounts\Contracts;

use App\Modules\SocialAccounts\Data\TokenSet;

interface RefreshesSocialTokens
{
    public function refresh(TokenSet $tokens): TokenSet;
}
