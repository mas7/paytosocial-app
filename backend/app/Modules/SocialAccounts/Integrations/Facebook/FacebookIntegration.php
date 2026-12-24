<?php

namespace App\Modules\SocialAccounts\Integrations\Facebook;

use App\Modules\Publishing\Contracts\SocialPublisher;
use App\Modules\Publishing\Data\PublishPayload;
use App\Modules\Publishing\Data\PublishResult;
use App\Modules\SocialAccounts\Contracts\ListsPartialDestinations;
use App\Modules\SocialAccounts\Contracts\SocialOAuthProvider;
use App\Modules\SocialAccounts\Data\ConnectedLogin;
use App\Modules\SocialAccounts\Data\ConnectionCredentials;
use App\Modules\SocialAccounts\Data\Destination;
use App\Modules\SocialAccounts\Data\DestinationListing;
use App\Modules\SocialAccounts\Data\PublishingChannel;
use App\Modules\SocialAccounts\Enums\ChannelKind;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Exceptions\AuthenticationExpired;
use App\Modules\SocialAccounts\Exceptions\InvalidPlatformPayload;
use App\Modules\SocialAccounts\Integrations\Support\ProviderHttp;
use App\Modules\SocialAccounts\Models\SocialOAuthAttempt;
use Illuminate\Http\Client\Response;

/** Connects a Facebook login, lists the Pages it can post to, and publishes Page feed posts with each Page's own token. */
final class FacebookIntegration implements ListsPartialDestinations, SocialOAuthProvider, SocialPublisher
{
    public const SCOPES = ['pages_show_list', 'pages_read_engagement', 'pages_manage_posts', 'business_management', 'public_profile'];

    /** Graph's code for an expired, revoked or otherwise invalid access token. */
    private const INVALID_TOKEN = 190;

    public function authorizationUrl(SocialOAuthAttempt $attempt): string
    {
        $config = config('services.social.facebook', []);

        return 'https://www.facebook.com/v21.0/dialog/oauth?'.http_build_query([
            'client_id' => $config['app_id'] ?? '',
            'redirect_uri' => $config['redirect_uri'] ?? '',
            'state' => $attempt->rawState(),
            'scope' => implode(' ', self::SCOPES),
            'response_type' => 'code',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function exchangeCode(string $code, SocialOAuthAttempt $attempt): ConnectedLogin
    {
        return MetaLogin::exchange($code, config('services.social.facebook', []), self::SCOPES);
    }

    /** Pages need the Create content task before PayToSocial can post to them. */
    public function destinations(ConnectionCredentials $credentials): array
    {
        return $this->destinationListing($credentials)->destinations;
    }

    /** Incomplete when FacebookPages could not read every Page (Business Manager failed, or the request cap was reached). */
    public function destinationListing(ConnectionCredentials $credentials): DestinationListing
    {
        $listing = FacebookPages::listing($credentials->tokens()->accessToken());
        $destinations = [];

        foreach ($listing['pages'] as $page) {
            $name = $page['name'] ?? null;
            if (! is_string($name) || $name === '') {
                continue;
            }

            $pageToken = is_string($page['access_token'] ?? null) && $page['access_token'] !== '' ? $page['access_token'] : null;
            $tasks = is_array($page['tasks'] ?? null) ? $page['tasks'] : [];
            $canPublish = $pageToken !== null && in_array('CREATE_CONTENT', $tasks, true);

            $destinations[] = new Destination(
                externalId: (string) $page['id'],
                platform: SocialPlatform::Facebook,
                kind: ChannelKind::Page,
                name: $name,
                handle: is_string($page['username'] ?? null) ? $page['username'] : null,
                avatarUrl: is_string($page['picture']['data']['url'] ?? null) ? $page['picture']['data']['url'] : null,
                canPublish: $canPublish,
                reason: $canPublish ? null : 'You need the Create content task on this Page',
                accessToken: $pageToken,
            );
        }

        return new DestinationListing($destinations, $listing['complete']);
    }

    public function publish(PublishingChannel $channel, PublishPayload $payload, string $idempotencyKey): PublishResult
    {
        $response = $this->graphJson(ProviderHttp::postFormResponse(
            'https://graph.facebook.com/v21.0/'.rawurlencode($channel->externalId).'/feed',
            ['message' => $payload->content],
            ['Authorization' => 'Bearer '.$channel->accessToken()],
        ));

        $postId = $response['id'] ?? null;

        if (! is_string($postId) || $postId === '') {
            throw new InvalidPlatformPayload;
        }

        return new PublishResult($postId, 'https://www.facebook.com/'.$postId);
    }

    /**
     * Graph reports an invalid token as HTTP 400 with error code 190, which
     * would otherwise read as a permanent rejection of the post.
     *
     * @return array<string, mixed>
     */
    private function graphJson(Response $response): array
    {
        if ($response->status() === 400 && $response->json('error.code') === self::INVALID_TOKEN) {
            throw new AuthenticationExpired;
        }

        return ProviderHttp::json($response);
    }
}
