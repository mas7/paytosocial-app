<?php

use App\Modules\Publishing\Models\PublishingTarget;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\OAuthBrowser;

uses(LazilyRefreshDatabase::class);

beforeEach(fn () => OAuthBrowser::use($this));

/**
 * The whole Facebook Page journey through the real HTTP surface, with only
 * Graph faked: connect, pick a Page, write a post to it and publish it.
 */
it('connects Facebook, adds one Page and publishes to it with that Page\'s token', function () {
    config([
        'paytosocial.frontend_url' => 'https://app.paytosocial.test',
        'services.social.facebook' => ['app_id' => 'facebook-app', 'app_secret' => 'facebook-secret', 'redirect_uri' => 'https://api.paytosocial.test/api/v1/social-accounts/oauth/facebook/callback'],
    ]);
    Http::preventStrayRequests();
    Http::fake([
        'graph.facebook.com/v21.0/oauth/access_token*' => ['access_token' => 'user-token', 'expires_in' => 5184000],
        'graph.facebook.com/v21.0/debug_token*' => ['data' => ['scopes' => ['pages_show_list', 'pages_manage_posts', 'business_management']]],
        'graph.facebook.com/v21.0/me/accounts*' => ['data' => [
            ['id' => 'page-bakery', 'name' => 'Corner Bakery', 'username' => 'cornerbakery', 'access_token' => 'bakery-page-token', 'tasks' => ['CREATE_CONTENT', 'MANAGE']],
            ['id' => 'page-cafe', 'name' => 'Side Cafe', 'access_token' => 'cafe-page-token', 'tasks' => ['CREATE_CONTENT']],
        ]],
        'graph.facebook.com/v21.0/me/businesses*' => ['data' => []],
        'graph.facebook.com/v21.0/me*' => ['id' => 'fb-user-1', 'name' => 'Dana Rivera'],
        'graph.facebook.com/v21.0/page-bakery/feed' => ['id' => 'page-bakery_123'],
    ]);
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $workspace = "/api/v1/workspaces/{$owner->workspace_id}";

    $authorizationUrl = $this->actingAs($owner->user)->postJson("{$workspace}/social-accounts/oauth/facebook", ['return_url' => '/dashboard/accounts'])
        ->assertOk()->json('data.authorization_url');
    parse_str((string) parse_url($authorizationUrl, PHP_URL_QUERY), $authorization);

    $callback = $this->get("/api/v1/social-accounts/oauth/facebook/callback?state={$authorization['state']}&code=fb-code");
    $connection = SocialConnection::query()->sole();
    $callback->assertRedirect("https://app.paytosocial.test/dashboard/accounts/add?connection={$connection->id}&platform=facebook");

    $destinations = $this->actingAs($owner->user)->getJson("{$workspace}/connections/{$connection->id}/destinations?platform=facebook")
        ->assertOk()->json('data.destinations');
    expect(array_column($destinations, 'external_id'))->toBe(['page-bakery', 'page-cafe']);

    $channelId = $this->actingAs($owner->user)->postJson("{$workspace}/connections/{$connection->id}/channels", ['platform' => 'facebook', 'external_ids' => ['page-bakery']])
        ->assertCreated()->json('data.channels.0.id');

    $postId = $this->actingAs($owner->user)->postJson("{$workspace}/posts", ['content' => 'Fresh sourdough at 7', 'targets' => [['channel_id' => $channelId]]])
        ->assertCreated()->assertJsonPath('data.targets.0.channel_id', $channelId)->json('data.id');

    $this->actingAs($owner->user)->postJson("{$workspace}/posts/{$postId}/publish")
        ->assertAccepted()
        ->assertJsonPath('data.status', 'published')
        ->assertJsonPath('data.targets.0.external_post_id', 'page-bakery_123');

    $feedCalls = collect(Http::recorded())->filter(fn (array $pair): bool => str_contains($pair[0]->url(), '/feed'))->values();
    expect($feedCalls)->toHaveCount(1)
        ->and($feedCalls[0][0]->url())->toBe('https://graph.facebook.com/v21.0/page-bakery/feed')
        ->and($feedCalls[0][0]->method())->toBe('POST')
        ->and($feedCalls[0][0]->header('Authorization'))->toBe(['Bearer bakery-page-token'])
        ->and(PublishingTarget::query()->sole()->external_post_id)->toBe('page-bakery_123');
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'page-cafe'));
});
