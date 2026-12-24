<?php

namespace App\Modules\SocialAccounts\Integrations\Support;

/**
 * The permissions a provider granted, read from the `scope` field of its
 * token response (space- or comma-separated). When the provider does not
 * say, the scopes that were requested are assumed.
 */
final class GrantedScopes
{
    /**
     * @param  array<string, mixed>  $tokenResponse
     * @param  list<string>  $requested
     * @return list<string>
     */
    public static function from(array $tokenResponse, array $requested): array
    {
        $scope = $tokenResponse['scope'] ?? null;

        if (! is_string($scope) || trim($scope) === '') {
            return $requested;
        }

        return array_values(array_unique(array_filter(
            preg_split('/[\s,]+/', $scope) ?: [],
            fn (string $value): bool => $value !== '',
        )));
    }
}
