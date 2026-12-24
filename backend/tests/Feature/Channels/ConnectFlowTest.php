<?php

use App\Modules\SocialAccounts\Actions\BeginSocialOAuth;
use App\Modules\SocialAccounts\Enums\ChannelStatus;
use App\Modules\SocialAccounts\Enums\ConnectionProvider;
use App\Modules\SocialAccounts\Enums\ConnectionStatus;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Events\ChannelAdded;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\ChannelOfficial;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Contract\SocialPlatforms\ProviderDataset;
use Tests\Support\OAuthBrowser;

uses(LazilyRefreshDatabase::class);

const FRONTEND = 'https://app.paytosocial.test';

beforeEach(function () {
    OAuthBrowser::use($this);
    config(['paytosocial.frontend_url' => FRONTEND.'/']);
    foreach (ProviderDataset::all() as $name => $case) {
        config(["services.social.{$name}" => $case['config']]);
    }
});

function connectThroughBrowser(WorkspaceMember $member, string $platform, array $fakes): TestResponse
{
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake($fakes);
    $state = app(BeginSocialOAuth::class)->execute($member->user, $member->workspace, SocialPlatform::from($platform), OAuthBrowser::TOKEN)['state'];

    return test()->get("/api/v1/social-accounts/oauth/{$platform}/callback?state={$state}&code=authorization-code");
}

/** A Facebook login whose one Page could be added straight away, so only the pick rule keeps it from being added. */
function metaLoginFakes(array $scopes): array
{
    return [
        'graph.facebook.com/v21.0/oauth/access_token*' => ['access_token' => 'user-token', 'expires_in' => 5184000],
        'graph.facebook.com/v21.0/me/accounts*' => ['data' => [
            ['id' => 'page-1', 'name' => 'Corner Bakery', 'access_token' => 'page-token', 'tasks' => ['CREATE_CONTENT'], 'instagram_business_account' => ['id' => 'ig-1', 'username' => 'bakery']],
        ]],
        'graph.facebook.com/v21.0/me/businesses*' => ['data' => []],
        'graph.facebook.com/v21.0/me*' => ['id' => 'fb-user-1', 'name' => 'Dana Rivera', 'picture' => ['data' => ['url' => 'https://cdn.test/dana.jpg']]],
        'graph.facebook.com/v21.0/debug_token*' => ['data' => ['scopes' => $scopes]],
    ];
}

it('saves a Facebook login without adding a channel and sends the browser to the pick screen', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);

    $response = connectThroughBrowser($member, 'facebook', metaLoginFakes(['pages_show_list', 'pages_manage_posts']));

    $connection = SocialConnection::query()->sole();
    $response->assertRedirect(FRONTEND."/dashboard/accounts/add?connection={$connection->id}&platform=facebook");
    expect($connection->provider)->toBe(ConnectionProvider::FacebookLogin)
        ->and($connection->workspace_id)->toBe($member->workspace_id)
        ->and($connection->connected_by_user_id)->toBe($member->user_id)
        ->and($connection->remote_user_id)->toBe('fb-user-1')
        ->and($connection->name)->toBe('Dana Rivera')
        ->and($connection->status)->toBe(ConnectionStatus::Active)
        ->and($connection->access_token)->toBe('user-token')
        ->and($connection->scopes)->toBe(['pages_show_list', 'pages_manage_posts'])
        ->and(Channel::query()->count())->toBe(0);
});

it('reuses the Facebook login when the same person connects Instagram, and keeps every granted scope', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    connectThroughBrowser($member, 'facebook', metaLoginFakes(['pages_show_list', 'pages_manage_posts']));

    $response = connectThroughBrowser($member, 'instagram', metaLoginFakes(['pages_show_list', 'instagram_basic', 'instagram_content_publish']));

    $connection = SocialConnection::query()->sole();
    $response->assertRedirect(FRONTEND."/dashboard/accounts/add?connection={$connection->id}&platform=instagram");
    expect($connection->scopes)->toEqualCanonicalizing(['pages_show_list', 'pages_manage_posts', 'instagram_basic', 'instagram_content_publish'])
        ->and(Channel::query()->count())->toBe(0);
});

it('sends a LinkedIn login to the pick screen', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    $case = ProviderDataset::all()['linkedin'];

    $response = connectThroughBrowser($member, 'linkedin', $case['oauth_fakes']);

    $connection = SocialConnection::query()->sole();
    $response->assertRedirect(FRONTEND."/dashboard/accounts/add?connection={$connection->id}&platform=linkedin");
    expect(Channel::query()->count())->toBe(0);
});

it('adds the one channel of a single-destination login straight away, and updates it on reconnect', function (string $platform) {
    Event::fake([ChannelAdded::class]);
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    $case = ProviderDataset::all()[$platform];
    $fakes = [...$case['oauth_fakes'], ...$case['destination_fakes']];

    connectThroughBrowser($member, $platform, $fakes)->assertRedirect(FRONTEND."/dashboard/accounts?connected={$platform}");
    Channel::query()->sole()->forceFill(['name' => 'Stale name'])->save();
    connectThroughBrowser($member, $platform, $fakes)->assertRedirect(FRONTEND."/dashboard/accounts?connected={$platform}");

    $connection = SocialConnection::query()->sole();
    $channel = Channel::query()->sole();
    $official = ChannelOfficial::query()->sole();
    expect($connection->remote_user_id)->toBe($case['login']['id'])
        ->and($connection->status)->toBe(ConnectionStatus::Active)
        ->and($channel->platform->value)->toBe($platform)
        ->and($channel->status)->toBe(ChannelStatus::Active)
        ->and($channel->name)->toBe($case['destinations'][0]['name'])
        ->and($official->channel_id)->toBe($channel->id)
        ->and($official->connection_id)->toBe($connection->id)
        ->and($official->external_id)->toBe($case['destinations'][0]['external_id']);
    Event::assertDispatchedTimes(ChannelAdded::class, 1);
})->with(['twitter', 'tiktok', 'threads', 'youtube', 'pinterest']);

it('sends a single-destination login to the pick screen when its one destination cannot be published to', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    $case = ProviderDataset::all()['youtube'];

    $response = connectThroughBrowser($member, 'youtube', [
        ...$case['oauth_fakes'],
        'youtube.googleapis.com/youtube/v3/channels*' => ['items' => []],
    ]);

    $connection = SocialConnection::query()->sole();
    $response->assertRedirect(FRONTEND."/dashboard/accounts/add?connection={$connection->id}&platform=youtube");
    expect(Channel::query()->count())->toBe(0);
});

it('answers API callers with the connection, its channels and what comes next', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    $case = ProviderDataset::all()['twitter'];
    Http::fake([...$case['oauth_fakes'], ...$case['destination_fakes']]);
    $state = app(BeginSocialOAuth::class)->execute($member->user, $member->workspace, SocialPlatform::Twitter, OAuthBrowser::TOKEN)['state'];

    $response = $this->getJson("/api/v1/social-accounts/oauth/twitter/callback?state={$state}&code=authorization-code")
        ->assertOk()
        ->assertJsonPath('data.next', 'done')
        ->assertJsonPath('data.connection.provider', 'x')
        ->assertJsonPath('data.channels.0.platform', 'twitter')
        ->assertJsonPath('data.channels.0.handle', 'writer');

    expect($response->getContent())->not->toContain('twitter-access', 'twitter-refresh');
});
