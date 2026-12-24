<?php

namespace App\Modules\SocialAccounts\Integrations\LinkedIn;

use App\Exceptions\DomainException;
use App\Modules\Publishing\Contracts\SocialPublisher;
use App\Modules\Publishing\Data\PublishPayload;
use App\Modules\Publishing\Data\PublishResult;
use App\Modules\SocialAccounts\Contracts\ListsDestinations;
use App\Modules\SocialAccounts\Contracts\RefreshesSocialTokens;
use App\Modules\SocialAccounts\Contracts\SocialOAuthProvider;
use App\Modules\SocialAccounts\Data\ConnectedLogin;
use App\Modules\SocialAccounts\Data\ConnectionCredentials;
use App\Modules\SocialAccounts\Data\Destination;
use App\Modules\SocialAccounts\Data\PublishingChannel;
use App\Modules\SocialAccounts\Data\TokenSet;
use App\Modules\SocialAccounts\Enums\ChannelKind;
use App\Modules\SocialAccounts\Enums\ConnectionProvider;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Exceptions\InvalidPlatformPayload;
use App\Modules\SocialAccounts\Integrations\Support\GrantedScopes;
use App\Modules\SocialAccounts\Integrations\Support\ProviderHttp;
use App\Modules\SocialAccounts\Models\SocialOAuthAttempt;
use Carbon\CarbonImmutable;

/** Exchanges LinkedIn OAuth codes, rotates tokens, and publishes member or organization posts. */
final class LinkedInIntegration implements ListsDestinations, RefreshesSocialTokens, SocialOAuthProvider, SocialPublisher
{
    public const SCOPES = ['openid', 'profile', 'email', 'w_member_social', 'r_organization_admin'];

    private const ORGANIZATION_POSTING_UNAVAILABLE = 'Posting as a LinkedIn Page needs LinkedIn Community Management API approval (w_organization_social), which PayToSocial does not have yet';

    public function authorizationUrl(SocialOAuthAttempt $attempt): string
    {
        $config = config('services.social.linkedin', []);

        return 'https://www.linkedin.com/oauth/v2/authorization?'.http_build_query([
            'response_type' => 'code',
            'client_id' => $config['client_id'] ?? '',
            'redirect_uri' => $config['redirect_uri'] ?? '',
            'scope' => implode(' ', self::SCOPES),
            'state' => $attempt->rawState(),
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function exchangeCode(string $code, SocialOAuthAttempt $attempt): ConnectedLogin
    {
        $config = config('services.social.linkedin', []);
        $tokens = ProviderHttp::postForm('https://www.linkedin.com/oauth/v2/accessToken', [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $config['redirect_uri'] ?? '',
            'client_id' => $config['client_id'] ?? '',
            'client_secret' => $config['client_secret'] ?? '',
        ]);
        $tokenSet = $this->tokenSet($tokens, 5184000);
        $profile = $this->profile($tokenSet->accessToken());

        return new ConnectedLogin(
            provider: ConnectionProvider::LinkedIn,
            remoteUserId: $profile['id'],
            name: $profile['name'],
            avatarUrl: $profile['picture'],
            scopes: GrantedScopes::from($tokens, self::SCOPES),
            tokens: $tokenSet,
        );
    }

    /**
     * The member's own profile, plus the Organizations (LinkedIn Pages) they
     * administer. Posting as an Organization needs LinkedIn's Community
     * Management approval (w_organization_social); until the login has it,
     * Organizations are listed but cannot be published to.
     */
    public function destinations(ConnectionCredentials $credentials): array
    {
        $token = $credentials->tokens()->accessToken();
        $profile = $this->profile($token);
        $canPostAsOrganization = $credentials->hasScope('w_organization_social');

        $destinations = [new Destination(
            externalId: $profile['id'],
            platform: SocialPlatform::LinkedIn,
            kind: ChannelKind::Profile,
            name: $profile['name'],
            handle: null,
            avatarUrl: $profile['picture'],
        )];

        foreach ($this->administeredOrganizations($token) as $organization) {
            $destinations[] = new Destination(
                externalId: $organization['id'],
                platform: SocialPlatform::LinkedIn,
                kind: ChannelKind::Organization,
                name: $organization['name'],
                handle: $organization['vanity_name'],
                avatarUrl: null,
                canPublish: $canPostAsOrganization,
                reason: $canPostAsOrganization ? null : self::ORGANIZATION_POSTING_UNAVAILABLE,
            );
        }

        return $destinations;
    }

    public function refresh(TokenSet $tokens): TokenSet
    {
        $config = config('services.social.linkedin', []);
        $response = ProviderHttp::postForm('https://www.linkedin.com/oauth/v2/accessToken', [
            'grant_type' => 'refresh_token',
            'refresh_token' => $tokens->refreshToken() ?? '',
            'client_id' => $config['client_id'] ?? '',
            'client_secret' => $config['client_secret'] ?? '',
        ]);

        return $this->tokenSet($response, 5184000, $tokens->refreshToken());
    }

    public function publish(PublishingChannel $channel, PublishPayload $payload, string $idempotencyKey): PublishResult
    {
        $author = $channel->kind === ChannelKind::Organization
            ? 'urn:li:organization:'.$channel->externalId
            : 'urn:li:person:'.$channel->externalId;
        $response = ProviderHttp::postJsonResponse('https://api.linkedin.com/rest/posts', [
            'author' => $author,
            'commentary' => ['text' => $payload->content],
            'visibility' => 'PUBLIC',
            'distribution' => ['feedDistribution' => 'MAIN_FEED', 'targetEntities' => [], 'thirdPartyDistributionChannels' => []],
            'lifecycleState' => 'PUBLISHED',
        ], $this->restHeaders($channel->accessToken()));
        ProviderHttp::ensureSuccessful($response);

        $remoteId = ProviderHttp::header($response, 'x-restli-id');

        if ($remoteId === null) {
            throw new InvalidPlatformPayload;
        }

        return new PublishResult(
            platformPostId: str_contains($remoteId, ':') ? (string) str($remoteId)->afterLast(':') : $remoteId,
            platformPostUrl: 'https://www.linkedin.com/feed/update/'.$remoteId,
        );
    }

    /** @return array{id: string, name: string, picture: string|null} */
    private function profile(string $accessToken): array
    {
        $profile = ProviderHttp::get('https://api.linkedin.com/v2/userinfo', ['Authorization' => 'Bearer '.$accessToken]);
        $id = $profile['sub'] ?? null;
        $name = $profile['name'] ?? null;
        if (! is_string($id) || ! is_string($name) || $id === '' || $name === '') {
            throw new InvalidPlatformPayload;
        }

        return ['id' => $id, 'name' => $name, 'picture' => is_string($profile['picture'] ?? null) ? $profile['picture'] : null];
    }

    /**
     * Organizations where the member is an approved ADMINISTRATOR. Listing
     * needs r_organization_admin; without it there are none.
     *
     * @return list<array{id: string, name: string, vanity_name: string|null}>
     */
    private function administeredOrganizations(string $accessToken): array
    {
        try {
            $response = ProviderHttp::get('https://api.linkedin.com/rest/organizationAcls?q=roleAssignee&role=ADMINISTRATOR&state=APPROVED', $this->restHeaders($accessToken));
        } catch (DomainException) {
            return [];
        }

        $organizations = [];

        foreach (is_array($response['elements'] ?? null) ? $response['elements'] : [] as $acl) {
            $urn = is_array($acl) ? ($acl['organization'] ?? null) : null;
            $id = is_string($urn) ? (string) str($urn)->afterLast(':') : '';

            if ($id === '' || isset($organizations[$id])) {
                continue;
            }

            $organization = $this->organization($id, $accessToken);
            $name = $organization['localizedName'] ?? null;

            $organizations[$id] = [
                'id' => $id,
                'name' => is_string($name) && $name !== '' ? $name : $id,
                'vanity_name' => is_string($organization['vanityName'] ?? null) ? $organization['vanityName'] : null,
            ];
        }

        return array_values($organizations);
    }

    /** @return array<string, mixed> the Organization's details, or none when LinkedIn will not show them */
    private function organization(string $id, string $accessToken): array
    {
        try {
            return ProviderHttp::get('https://api.linkedin.com/rest/organizations/'.rawurlencode($id), $this->restHeaders($accessToken));
        } catch (DomainException) {
            return [];
        }
    }

    /** @return array<string, string> */
    private function restHeaders(string $accessToken): array
    {
        return [
            'Authorization' => 'Bearer '.$accessToken,
            'LinkedIn-Version' => $this->apiVersion(),
            'X-Restli-Protocol-Version' => '2.0.0',
        ];
    }

    /**
     * LinkedIn sunsets each monthly API version about a year after release,
     * so the version is configuration that must be bumped regularly.
     */
    private function apiVersion(): string
    {
        return (string) config('services.social.linkedin.api_version');
    }

    /** @param array<string, mixed> $data */
    private function tokenSet(array $data, int $defaultLifetime, ?string $fallbackRefreshToken = null): TokenSet
    {
        $accessToken = $data['access_token'] ?? null;
        if (! is_string($accessToken) || $accessToken === '') {
            throw new InvalidPlatformPayload;
        }

        $lifetime = is_numeric($data['expires_in'] ?? null) ? (int) $data['expires_in'] : $defaultLifetime;

        return new TokenSet(
            $accessToken,
            is_string($data['refresh_token'] ?? null) ? $data['refresh_token'] : $fallbackRefreshToken,
            CarbonImmutable::now()->addSeconds($lifetime),
            null,
        );
    }
}
