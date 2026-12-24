<?php

namespace App\Modules\SocialAccounts\Data;

use App\Modules\SocialAccounts\Enums\ConnectionProvider;

/** What an integration needs to call the provider on behalf of a stored login. */
final readonly class ConnectionCredentials
{
    /** @param list<string> $scopes */
    public function __construct(
        public ConnectionProvider $provider,
        public string $remoteUserId,
        public array $scopes,
        private TokenSet $tokens,
    ) {}

    public function tokens(): TokenSet
    {
        return $this->tokens;
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->scopes, true);
    }
}
