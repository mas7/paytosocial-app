<?php

use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Publishing\Models\Post;
use App\Modules\Publishing\Models\PublishingTarget;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Queries\ListChannelOptions;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Contract\SocialPlatforms\ProviderDataset;

uses(LazilyRefreshDatabase::class);

const OPTIONS_API_KEY = 'ptsl_live_32323232323232323232';

beforeEach(function () {
    foreach (ProviderDataset::all() as $name => $case) {
        config(["services.social.{$name}" => $case['config']]);
    }

    Http::preventStrayRequests();
    $this->member = WorkspaceMember::factory()->create(['role' => 'member']);
    $this->creatorInfo = [
        'privacy_level_options' => ['FOLLOWER_OF_CREATOR', 'SELF_ONLY'],
        'comment_disabled' => true,
        'duet_disabled' => false,
        'stitch_disabled' => false,
    ];
});

/** Pinterest lists board-1 (section-1) on every boards call, plus whatever was added since; TikTok answers with $test->creatorInfo. */
function fakeValidationProviders(array $extraBoards = []): void
{
    $boardsCalls = 0;
    Http::fake([
        'api.pinterest.com/v5/boards/board-1/sections*' => ['items' => [['id' => 'section-1', 'name' => 'Sourdough']], 'bookmark' => null],
        'api.pinterest.com/v5/boards*' => function () use (&$boardsCalls, $extraBoards) {
            $boardsCalls++;

            return Http::response(['items' => [['id' => 'board-1', 'name' => 'Recipes'], ...($extraBoards[$boardsCalls] ?? [])], 'bookmark' => null]);
        },
        'open.tiktokapis.com/v2/post/publish/creator_info/query/' => fn () => Http::response(['data' => test()->creatorInfo, 'error' => ['code' => 'ok']]),
    ]);
}

function validationChannel(string $workspaceId, string $platform, array $connection = []): Channel
{
    return Channel::factory()->connected($connection === [] ? ['access_token' => 'login-token'] : $connection)->create(['workspace_id' => $workspaceId, 'platform' => $platform]);
}

function createPostWith(WorkspaceMember $member, Channel $channel, array $settings)
{
    return test()->actingAs($member->user)->postJson("/api/v1/workspaces/{$member->workspace_id}/posts", [
        'content' => 'Fresh bread',
        'targets' => [['channel_id' => $channel->id, 'platform_settings' => $settings]],
    ]);
}

function validationBoardCalls(): int
{
    return count(Http::recorded(fn (Request $request): bool => str_contains($request->url(), '/v5/boards?')));
}

it('requires a Pinterest board', function () {
    fakeValidationProviders();
    $pinterest = validationChannel($this->member->workspace_id, 'pinterest');

    createPostWith($this->member, $pinterest, [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['targets.0.platform_settings.board_id'], 'error.details.errors');

    Http::assertNothingSent();
});

it('refuses a board the Pinterest account does not have', function () {
    fakeValidationProviders();
    $pinterest = validationChannel($this->member->workspace_id, 'pinterest');

    createPostWith($this->member, $pinterest, ['board_id' => 'board-9'])
        ->assertUnprocessable()
        ->assertJsonPath('error.details.errors', ['targets.0.platform_settings.board_id' => ["Choose one of this Pinterest account's boards."]]);

    expect(Post::query()->count())->toBe(0);
});

it('checks Pinterest boards for API-key posts too', function () {
    fakeValidationProviders();
    $apiKey = WorkspaceApiKey::factory()->create(['key_hash' => hash('sha256', OPTIONS_API_KEY), 'scopes' => ['posts:write']]);
    $pinterest = validationChannel($apiKey->workspace_id, 'pinterest');
    $post = fn (array $settings) => $this->withToken(OPTIONS_API_KEY)->postJson('/api/v1/posts', [
        'content' => 'Fresh bread',
        'targets' => [['channel_id' => $pinterest->id, 'platform_settings' => $settings]],
    ]);

    $post([])->assertUnprocessable()->assertJsonValidationErrors(['targets.0.platform_settings.board_id'], 'error.details.errors');
    $post(['board_id' => 'board-9'])->assertUnprocessable()->assertJsonValidationErrors(['targets.0.platform_settings.board_id'], 'error.details.errors');
    expect(Post::query()->count())->toBe(0);

    $post(['board_id' => 'board-1'])->assertCreated()->assertJsonPath('data.targets.0.platform_settings.board_id', 'board-1');
});

it('stores a listed board and section', function () {
    fakeValidationProviders();
    $pinterest = validationChannel($this->member->workspace_id, 'pinterest');

    createPostWith($this->member, $pinterest, ['board_id' => 'board-1', 'board_section_id' => 'section-1'])
        ->assertCreated()
        ->assertJsonPath('data.targets.0.platform_settings', ['board_id' => 'board-1', 'board_section_id' => 'section-1']);

    expect(PublishingTarget::query()->sole()->platform_settings)->toBe(['board_id' => 'board-1', 'board_section_id' => 'section-1']);
});

it('looks again for a board missing from the cached list before refusing it', function () {
    // The second boards call (the fresh one) lists a board made since the first.
    fakeValidationProviders([2 => [['id' => 'board-new', 'name' => 'New board']]]);
    $pinterest = validationChannel($this->member->workspace_id, 'pinterest');

    createPostWith($this->member, $pinterest, ['board_id' => 'board-1'])->assertCreated();
    expect(validationBoardCalls())->toBe(1);

    createPostWith($this->member, $pinterest, ['board_id' => 'board-new'])->assertCreated();
    expect(validationBoardCalls())->toBe(2);
});

it('refuses a section that is not on the chosen board', function () {
    fakeValidationProviders();
    $pinterest = validationChannel($this->member->workspace_id, 'pinterest');

    createPostWith($this->member, $pinterest, ['board_id' => 'board-1', 'board_section_id' => 'section-9'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['targets.0.platform_settings.board_section_id'], 'error.details.errors');

    expect(Post::query()->count())->toBe(0);
});

it('checks YouTube and Instagram settings against their fixed lists', function (string $platform, array $settings, ?string $errorKey, array $connection = []) {
    $channel = validationChannel($this->member->workspace_id, $platform, $connection);

    $response = createPostWith($this->member, $channel, $settings);

    $errorKey === null
        ? $response->assertCreated()
        : $response->assertUnprocessable()->assertJsonValidationErrors([$errorKey], 'error.details.errors');
    Http::assertNothingSent();
})->with([
    'youtube playlist' => ['youtube', ['playlist_id' => 'PL1'], 'targets.0.platform_settings.playlist_id'],
    'youtube friends' => ['youtube', ['privacy' => 'friends'], 'targets.0.platform_settings.privacy'],
    'youtube unlisted' => ['youtube', ['privacy' => 'unlisted'], null],
    'instagram carousel' => ['instagram', ['post_type' => 'carousel'], 'targets.0.platform_settings.post_type'],
    'instagram reel through facebook' => ['instagram', ['post_type' => 'reel'], null, ['provider' => 'facebook_login']],
    'instagram story through instagram login' => ['instagram', ['post_type' => 'story'], null, ['provider' => 'instagram_login']],
]);

it('says YouTube playlists are not supported', function () {
    $youtube = validationChannel($this->member->workspace_id, 'youtube');

    createPostWith($this->member, $youtube, ['playlist_id' => 'PL1'])
        ->assertUnprocessable()
        ->assertJsonPath('error.details.errors', ['targets.0.platform_settings.playlist_id' => ['This setting is not supported for youtube.']]);
});

it('accepts a TikTok privacy level only when the creator offers it, asking TikTok on every save', function () {
    fakeValidationProviders();
    $tiktok = validationChannel($this->member->workspace_id, 'tiktok');

    createPostWith($this->member, $tiktok, ['privacy_level' => 'FOLLOWER_OF_CREATOR'])
        ->assertCreated()
        ->assertJsonPath('data.targets.0.platform_settings.privacy_level', 'FOLLOWER_OF_CREATOR');
    createPostWith($this->member, $tiktok, ['privacy_level' => 'PUBLIC_TO_EVERYONE'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['targets.0.platform_settings.privacy_level'], 'error.details.errors');

    Http::assertSentCount(2);
    expect(Post::query()->count())->toBe(1);
});

it('keeps an interaction off that the TikTok creator has turned off', function () {
    fakeValidationProviders();
    $tiktok = validationChannel($this->member->workspace_id, 'tiktok');

    createPostWith($this->member, $tiktok, ['privacy_level' => 'SELF_ONLY', 'disable_comment' => false])
        ->assertUnprocessable()
        ->assertJsonPath('error.details.errors', ['targets.0.platform_settings.disable_comment' => ['This creator has turned off comments on TikTok, so they stay off.']]);
    createPostWith($this->member, $tiktok, ['privacy_level' => 'SELF_ONLY', 'disable_comment' => true, 'disable_duet' => false])->assertCreated();
});

it('makes no provider call when any target has a shape error', function (array $settings) {
    fakeValidationProviders();
    $pinterest = validationChannel($this->member->workspace_id, 'pinterest');
    $tiktok = validationChannel($this->member->workspace_id, 'tiktok');

    $this->actingAs($this->member->user)->postJson("/api/v1/workspaces/{$this->member->workspace_id}/posts", [
        'content' => 'Fresh bread',
        'targets' => [
            ['channel_id' => $pinterest->id, 'platform_settings' => ['board_id' => 'board-1']],
            ['channel_id' => $tiktok->id, 'platform_settings' => $settings],
        ],
    ])->assertUnprocessable();

    Http::assertNothingSent();
})->with([
    'unknown key' => [['privacy_level' => 'SELF_ONLY', 'music' => 'on']],
    'missing privacy level' => [[]],
]);

it('cannot check a list from the provider for a channel that cannot be published to, and saves nothing', function (Closure $makeChannel, string $code) {
    fakeValidationProviders();
    $pinterest = $makeChannel($this->member->workspace_id);

    createPostWith($this->member, $pinterest, ['board_id' => 'board-1'])
        ->assertConflict()
        ->assertJsonPath('error.code', $code);

    expect(Post::query()->count())->toBe(0)
        ->and(PublishingTarget::query()->count())->toBe(0);
    Http::assertNothingSent();
})->with([
    'login needs reconnecting' => [fn (string $workspaceId) => validationChannel($workspaceId, 'pinterest', ['access_token' => 'login-token', 'status' => 'needs_reconnect']), 'CHANNEL_NEEDS_RECONNECT'],
    'lost access' => [fn (string $workspaceId) => tap(validationChannel($workspaceId, 'pinterest'))->update(['status' => 'lost_access']), 'CHANNEL_LOST_ACCESS'],
]);

it('checks the new targets when a post is edited', function () {
    fakeValidationProviders();
    $pinterest = validationChannel($this->member->workspace_id, 'pinterest');
    $post = Post::factory()->forChannel($pinterest, ['platform_settings' => ['board_id' => 'board-1']])->create(['workspace_id' => $this->member->workspace_id, 'user_id' => $this->member->user_id]);

    $this->actingAs($this->member->user)->patchJson("/api/v1/workspaces/{$this->member->workspace_id}/posts/{$post->id}", [
        'targets' => [['channel_id' => $pinterest->id, 'platform_settings' => ['board_id' => 'board-9']]],
    ])->assertUnprocessable()->assertJsonValidationErrors(['targets.0.platform_settings.board_id'], 'error.details.errors');

    expect($post->targets()->sole()->platform_settings)->toBe(['board_id' => 'board-1']);
});

it('looks boards up a bounded number of times for batches full of boards the account does not have', function () {
    fakeValidationProviders();
    $apiKey = WorkspaceApiKey::factory()->create(['key_hash' => hash('sha256', OPTIONS_API_KEY), 'scopes' => ['posts:write']]);
    $pinterest = validationChannel($apiKey->workspace_id, 'pinterest');
    $batch = fn () => $this->withToken(OPTIONS_API_KEY)->postJson('/api/v1/batch', ['operations' => array_map(fn (int $i): array => [
        'method' => 'POST',
        'path' => '/v1/posts',
        'id' => "op-{$i}",
        'body' => ['content' => 'Pin', 'targets' => array_fill(0, 1, ['channel_id' => $pinterest->id, 'platform_settings' => ['board_id' => "board-unknown-{$i}"]])],
    ], range(1, 20))])->assertOk()->assertJsonPath('data.summary.failed', 20);

    // The first batch reads the list once and reuses it for every operation.
    $batch();
    expect(validationBoardCalls())->toBe(1);

    // A later batch looks again once, for boards made since; then not again for a while.
    $batch();
    expect(validationBoardCalls())->toBe(2);
    $batch();
    expect(validationBoardCalls())->toBe(2)
        ->and(Post::query()->count())->toBe(0);
});

it('stops asking providers for options once the workspace has used its budget, without blocking fixed lists', function () {
    fakeValidationProviders();
    $tiktok = validationChannel($this->member->workspace_id, 'tiktok');
    $youtube = validationChannel($this->member->workspace_id, 'youtube');
    for ($read = 0; $read < ListChannelOptions::LIVE_READS_PER_MINUTE; $read++) {
        RateLimiter::hit("channel-options-live:{$this->member->workspace_id}", 60);
    }

    createPostWith($this->member, $tiktok, ['privacy_level' => 'SELF_ONLY'])
        ->assertTooManyRequests()
        ->assertJsonPath('error.code', 'RATE_LIMIT_EXCEEDED');
    createPostWith($this->member, $youtube, ['privacy' => 'unlisted'])->assertCreated();
    Http::assertNothingSent();

    $other = WorkspaceMember::factory()->create(['role' => 'member']);
    fakeValidationProviders();
    createPostWith($other, validationChannel($other->workspace_id, 'tiktok'), ['privacy_level' => 'SELF_ONLY'])->assertCreated();
});

it('rate-limits post writes per user', function () {
    $twitter = validationChannel($this->member->workspace_id, 'twitter');

    for ($write = 0; $write < 60; $write++) {
        createPostWith($this->member, $twitter, [])->assertCreated();
    }

    createPostWith($this->member, $twitter, [])->assertTooManyRequests()->assertJsonPath('error.code', 'RATE_LIMIT_EXCEEDED');
    $teammate = WorkspaceMember::factory()->create(['workspace_id' => $this->member->workspace_id, 'role' => 'member']);
    createPostWith($teammate, $twitter, [])->assertCreated();
});

it('rate-limits post writes and batches per API key', function () {
    $apiKey = WorkspaceApiKey::factory()->create(['key_hash' => hash('sha256', OPTIONS_API_KEY), 'scopes' => ['posts:write']]);
    $twitter = validationChannel($apiKey->workspace_id, 'twitter');

    for ($write = 0; $write < 60; $write++) {
        $this->withToken(OPTIONS_API_KEY)->postJson('/api/v1/batch', ['operations' => [['method' => 'DELETE', 'path' => '/v1/posts/'.fake()->uuid()]]])->assertOk();
    }

    $this->withToken(OPTIONS_API_KEY)->postJson('/api/v1/posts', ['content' => 'API', 'targets' => [['channel_id' => $twitter->id]]])
        ->assertTooManyRequests()
        ->assertJsonPath('error.code', 'RATE_LIMIT_EXCEEDED');
    $otherKey = 'ptsl_live_33333333333333333333';
    WorkspaceApiKey::factory()->create(['workspace_id' => $apiKey->workspace_id, 'key_hash' => hash('sha256', $otherKey), 'scopes' => ['posts:write']]);
    $this->withToken($otherKey)->postJson('/api/v1/posts', ['content' => 'API', 'targets' => [['channel_id' => $twitter->id]]])->assertCreated();
});

it('makes no provider call when the edited post can no longer change', function () {
    fakeValidationProviders();
    $pinterest = validationChannel($this->member->workspace_id, 'pinterest');
    $post = Post::factory()->forChannel($pinterest, ['status' => 'published', 'platform_settings' => ['board_id' => 'board-1']])
        ->create(['workspace_id' => $this->member->workspace_id, 'user_id' => $this->member->user_id, 'status' => 'published']);

    $this->actingAs($this->member->user)->patchJson("/api/v1/workspaces/{$this->member->workspace_id}/posts/{$post->id}", [
        'targets' => [['channel_id' => $pinterest->id, 'platform_settings' => ['board_id' => 'board-1']]],
    ])->assertConflict();

    Http::assertNothingSent();
});
