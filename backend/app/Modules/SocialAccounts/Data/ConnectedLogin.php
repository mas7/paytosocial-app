<?php

namespace App\Modules\SocialAccounts\Data;

use App\Modules\SocialAccounts\Enums\ConnectionProvider;

/** Who logged in through OAuth and the tokens the provider issued. It says nothing about where posts go. */
final readonly class ConnectedLogin
{
    /** @param list<string> $scopes the permissions the provider granted */
    public function __construct(
        public ConnectionProvider $provider,
        public string $remoteUserId,
        public string $name,
        public ?string $avatarUrl,
        public array $scopes,
        private TokenSet $tokens,
    ) {}

    public function tokens(): TokenSet
    {
        return $this->tokens;
    }
}
