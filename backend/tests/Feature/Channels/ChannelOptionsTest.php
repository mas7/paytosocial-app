<?php

use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\ChannelOfficial;
use App\Modules\SocialAccounts\Models\PlatformSetting;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Contract\SocialPlatforms\ProviderDataset;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    foreach (ProviderDataset::all() as $name => $case) {
        config(["services.social.{$name}" => $case['config']]);
    }

    Http::preventStrayRequests();
    Http::fake([
        'api.pinterest.com/v5/boards/board-1/sections*' => ['items' => [['id' => 'section-1', 'name' => 'Sourdough']], 'bookmark' => null],
        'api.pinterest.com/v5/boards*' => ['items' => [['id' => 'board-1', 'name' => 'Recipes']], 'bookmark' => null],
        'open.tiktokapis.com/v2/post/publish/creator_info/query/' => [
            'data' => ['creator_nickname' => 'Corner Bakery', 'creator_username' => 'bakery', 'privacy_level_options' => ['FOLLOWER_OF_CREATOR', 'SELF_ONLY'], 'comment_disabled' => true, 'duet_disabled' => false, 'stitch_disabled' => false],
            'error' => ['code' => 'ok'],
        ],
    ]);

    $this->member = WorkspaceMember::factory()->create(['role' => 'member']);
});

function optionsUrl(WorkspaceMember $member, Channel $channel, string $name, string $query = ''): string
{
    return "/api/v1/workspaces/{$member->workspace_id}/channels/{$channel->id}/options/{$name}{$query}";
}

function optionsChannelIn(string $workspaceId, string $platform, array $connection = []): Channel
{
    return Channel::factory()
        ->connected(['access_token' => "{$platform}-login-secret", ...$connection])
        ->create(['workspace_id' => $workspaceId, 'platform' => $platform]);
}

function pinterestBoardCalls(): int
{
    return count(Http::recorded(fn (Request $request): bool => str_contains($request->url(), '/v5/boards?')));
}

function creatorInfoCalls(): int
{
    return count(Http::recorded(fn (Request $request): bool => str_contains($request->url(), 'creator_info')));
}

it('lists a Pinterest channel\'s boards without revealing its token', function () {
    $channel = optionsChannelIn($this->member->workspace_id, 'pinterest');

    $response = $this->actingAs($this->member->user)->getJson(optionsUrl($this->member, $channel, 'boards'))
        ->assertOk()
        ->assertJsonPath('success', true);

    expect($response->json('data'))->toBe([
        'name' => 'boards',
        'available' => true,
        'reason' => null,
        'options' => [['value' => 'board-1', 'label' => 'Recipes']],
    ])->and($response->getContent())->not->toContain('pinterest-login-secret', 'access_token');
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer pinterest-login-secret'));
});

it('lists the sections of one of the channel\'s boards', function () {
    $channel = optionsChannelIn($this->member->workspace_id, 'pinterest');

    $this->actingAs($this->member->user)->getJson(optionsUrl($this->member, $channel, 'sections', '?board_id=board-1'))
        ->assertOk()
        ->assertJsonPath('data.name', 'sections')
        ->assertJsonPath('data.options', [['value' => 'section-1', 'label' => 'Sourdough']]);
});

it('serves TikTok creator info with the creator and their disabled interactions', function () {
    $channel = optionsChannelIn($this->member->workspace_id, 'tiktok');

    $this->actingAs($this->member->user)->getJson(optionsUrl($this->member, $channel, 'creator_info'))
        ->assertOk()
        ->assertJsonPath('data.options', [['value' => 'FOLLOWER_OF_CREATOR', 'label' => 'Followers'], ['value' => 'SELF_ONLY', 'label' => 'Only me']])
        ->assertJsonPath('data.creator.nickname', 'Corner Bakery')
        ->assertJsonPath('data.interactions.comment_disabled', true);
});

it('caches Pinterest boards for ten minutes', function () {
    $channel = optionsChannelIn($this->member->workspace_id, 'pinterest');
    $url = optionsUrl($this->member, $channel, 'boards');

    $this->actingAs($this->member->user)->getJson($url)->assertOk();
    $this->actingAs($this->member->user)->getJson($url)->assertOk();
    expect(pinterestBoardCalls())->toBe(1);

    $this->travel(11)->minutes();
    $this->actingAs($this->member->user)->getJson($url)->assertOk();
    expect(pinterestBoardCalls())->toBe(2);
});

it('asks TikTok for creator info on every request', function () {
    $channel = optionsChannelIn($this->member->workspace_id, 'tiktok');
    $url = optionsUrl($this->member, $channel, 'creator_info');

    $this->actingAs($this->member->user)->getJson($url)->assertOk();
    $this->actingAs($this->member->user)->getJson($url)->assertOk();

    expect(creatorInfoCalls())->toBe(2);
});

it('answers the static lists without a provider call', function (string $platform, string $name, array $values) {
    $channel = optionsChannelIn($this->member->workspace_id, $platform);

    $response = $this->actingAs($this->member->user)->getJson(optionsUrl($this->member, $channel, $name))->assertOk();

    expect(collect($response->json('data.options'))->pluck('value')->all())->toBe($values);
    Http::assertNothingSent();
})->with([
    'youtube privacy' => ['youtube', 'privacy', ['public', 'unlisted', 'private']],
    'instagram post types' => ['instagram', 'post_types', ['post', 'reel', 'story']],
]);

it('does not know option names outside the route list', function () {
    $channel = optionsChannelIn($this->member->workspace_id, 'youtube');

    $this->actingAs($this->member->user)->getJson(optionsUrl($this->member, $channel, 'playlists'))->assertNotFound();
    Http::assertNothingSent();
});

it('does not find an option the channel\'s platform does not offer', function (string $platform, string $name) {
    $channel = optionsChannelIn($this->member->workspace_id, $platform);

    $this->actingAs($this->member->user)->getJson(optionsUrl($this->member, $channel, $name))
        ->assertNotFound()
        ->assertJsonPath('error.code', 'NOT_FOUND');
    Http::assertNothingSent();
})->with([
    'boards on tiktok' => ['tiktok', 'boards'],
    'creator info on pinterest' => ['pinterest', 'creator_info'],
    'post types on twitter' => ['twitter', 'post_types'],
]);

it('needs one of the channel\'s boards to list sections', function (string $query) {
    $channel = optionsChannelIn($this->member->workspace_id, 'pinterest');

    $this->actingAs($this->member->user)->getJson(optionsUrl($this->member, $channel, 'sections', $query))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['board_id'], 'error.details.errors');
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/sections'));
})->with([
    'no board' => [''],
    'someone else\'s board' => ['?board_id=board-9'],
]);

it('does not find removed channels or channels in another workspace', function (Closure $channel) {
    $this->actingAs($this->member->user)->getJson(optionsUrl($this->member, $channel(), 'boards'))->assertNotFound();
    Http::assertNothingSent();
})->with([
    'removed' => [fn () => tap(optionsChannelIn(test()->member->workspace_id, 'pinterest'))->delete()],
    'another workspace' => [fn () => optionsChannelIn(WorkspaceMember::factory()->create()->workspace_id, 'pinterest')],
]);

it('refuses a switched-off platform before calling it', function () {
    $channel = optionsChannelIn($this->member->workspace_id, 'pinterest');
    PlatformSetting::query()->create(['platform' => 'pinterest', 'enabled' => false]);

    $this->actingAs($this->member->user)->getJson(optionsUrl($this->member, $channel, 'boards'))
        ->assertConflict()
        ->assertJsonPath('error.code', 'PLATFORM_DISABLED');
    Http::assertNothingSent();
});

it('needs a working login for lists read from the provider, but not for static lists', function () {
    $pinterest = optionsChannelIn($this->member->workspace_id, 'pinterest', ['status' => 'needs_reconnect']);
    $youtube = optionsChannelIn($this->member->workspace_id, 'youtube', ['status' => 'needs_reconnect']);
    $instagram = optionsChannelIn($this->member->workspace_id, 'instagram', ['status' => 'needs_reconnect']);

    $lostAccess = tap(optionsChannelIn($this->member->workspace_id, 'pinterest'))->update(['status' => 'lost_access']);

    $this->actingAs($this->member->user)->getJson(optionsUrl($this->member, $pinterest, 'boards'))
        ->assertConflict()
        ->assertJsonPath('error.code', 'CHANNEL_NEEDS_RECONNECT');
    $this->actingAs($this->member->user)->getJson(optionsUrl($this->member, $lostAccess, 'boards'))
        ->assertConflict()
        ->assertJsonPath('error.code', 'CHANNEL_LOST_ACCESS');
    $this->actingAs($this->member->user)->getJson(optionsUrl($this->member, $youtube, 'privacy'))->assertOk();
    $this->actingAs($this->member->user)->getJson(optionsUrl($this->member, $instagram, 'post_types'))->assertOk();
    Http::assertNothingSent();
});

it('uses the channel\'s login, not another login in the workspace', function () {
    $channel = optionsChannelIn($this->member->workspace_id, 'pinterest');
    SocialConnection::factory()->create(['workspace_id' => $this->member->workspace_id, 'provider' => 'pinterest', 'access_token' => 'other-login']);

    $this->actingAs($this->member->user)->getJson(optionsUrl($this->member, $channel, 'boards'))->assertOk();

    expect(ChannelOfficial::query()->findOrFail($channel->id)->connection_id)->not->toBeNull();
    Http::assertNotSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer other-login'));
});

it('reads one TikTok creator\'s info at most fifteen times a minute, below TikTok\'s own limit', function () {
    $channel = optionsChannelIn($this->member->workspace_id, 'tiktok');
    $url = optionsUrl($this->member, $channel, 'creator_info');

    for ($request = 0; $request < 15; $request++) {
        $this->actingAs($this->member->user)->getJson($url)->assertOk();
    }

    $this->actingAs($this->member->user)->getJson($url)
        ->assertTooManyRequests()
        ->assertJsonPath('error.code', 'RATE_LIMIT_EXCEEDED');
    expect(creatorInfoCalls())->toBe(15);

    $other = optionsChannelIn($this->member->workspace_id, 'tiktok');
    $this->actingAs($this->member->user)->getJson(optionsUrl($this->member, $other, 'creator_info'))->assertOk();
});
