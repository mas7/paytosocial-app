<?php

use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Publishing\Models\Post;
use App\Modules\SocialAccounts\Models\Channel;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(LazilyRefreshDatabase::class);

beforeEach(function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-10 12:00:00', 'UTC'));
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

it('returns workspace overview, platform totals, performance, and a zero-filled timeline', function () {
    $rawKey = 'ptsl_live_12121212121212121212';
    $key = WorkspaceApiKey::factory()->create([
        'key_hash' => hash('sha256', $rawKey),
        'scopes' => ['analytics:read'],
    ]);
    $instagram = Channel::factory()->create([
        'workspace_id' => $key->workspace_id,
        'platform' => 'instagram',
    ]);
    $twitter = Channel::factory()->create([
        'workspace_id' => $key->workspace_id,
        'platform' => 'twitter',
    ]);

    Post::factory()->forChannel($instagram, ['status' => 'pending'])->create([
        'user_id' => $key->created_by,
        'workspace_id' => $key->workspace_id,
        'status' => 'draft',
        'created_at' => CarbonImmutable::parse('2026-09-09 10:00:00', 'UTC'),
    ]);
    Post::factory()->forChannel($instagram, ['status' => 'pending'])->create([
        'user_id' => $key->created_by,
        'workspace_id' => $key->workspace_id,
        'status' => 'scheduled',
        'scheduled_for' => CarbonImmutable::parse('2026-09-11 10:00:00', 'UTC'),
        'created_at' => CarbonImmutable::parse('2026-09-09 11:00:00', 'UTC'),
    ]);
    Post::factory()->forChannel($instagram, ['status' => 'published', 'published_at' => CarbonImmutable::parse('2026-09-09 13:00:00', 'UTC')])->create([
        'user_id' => $key->created_by,
        'workspace_id' => $key->workspace_id,
        'status' => 'published',
        'scheduled_for' => CarbonImmutable::parse('2026-09-09 12:00:00', 'UTC'),
        'published_at' => CarbonImmutable::parse('2026-09-09 13:00:00', 'UTC'),
        'created_at' => CarbonImmutable::parse('2026-09-08 12:00:00', 'UTC'),
    ]);
    Post::factory()->forChannel($twitter, ['status' => 'failed'])->create([
        'user_id' => $key->created_by,
        'workspace_id' => $key->workspace_id,
        'status' => 'failed',
        'created_at' => CarbonImmutable::parse('2026-09-10 08:00:00', 'UTC'),
    ]);
    Post::factory()->forChannel($twitter, ['status' => 'published', 'published_at' => CarbonImmutable::parse('2026-08-01 13:00:00', 'UTC')])->create([
        'user_id' => $key->created_by,
        'workspace_id' => $key->workspace_id,
        'status' => 'published',
        'published_at' => CarbonImmutable::parse('2026-08-01 13:00:00', 'UTC'),
        'created_at' => CarbonImmutable::parse('2026-08-01 12:00:00', 'UTC'),
    ]);

    $response = $this->withToken($rawKey)
        ->getJson("/api/v1/workspaces/{$key->workspace_id}/analytics?period=7d")
        ->assertOk()
        ->assertJsonPath('data.workspace_id', $key->workspace_id)
        ->assertJsonPath('data.period', '7d')
        ->assertJsonPath('data.overview.total_posts', 4)
        ->assertJsonPath('data.overview.published_posts', 1)
        ->assertJsonPath('data.overview.scheduled_posts', 1)
        ->assertJsonPath('data.overview.failed_posts', 1)
        ->assertJsonPath('data.overview.draft_posts', 1)
        ->assertJsonPath('data.platforms.0.platform', 'instagram')
        ->assertJsonPath('data.platforms.0.total_posts', 3)
        ->assertJsonPath('data.platforms.0.published_posts', 1)
        ->assertJsonPath('data.platforms.0.success_rate', 33.33)
        ->assertJsonPath('data.platforms.1.platform', 'twitter')
        ->assertJsonPath('data.platforms.1.total_posts', 1)
        ->assertJsonPath('data.performance.average_publish_time', 3600)
        ->assertJsonPath('data.performance.total_failures', 1)
        ->assertJsonPath('data.performance.retry_rate', null);

    expect($response->json('data.timeline.posts_by_day'))->toHaveCount(7)
        ->and($response->json('data.timeline.posts_by_day.0'))->toMatchArray([
            'date' => '2026-09-04',
            'count' => 0,
            'published' => 0,
            'failed' => 0,
        ])
        ->and($response->json('data.timeline.posts_by_day.5'))->toMatchArray([
            'date' => '2026-09-09',
            'count' => 2,
            'published' => 0,
            'failed' => 0,
        ])
        ->and($response->json('data.timeline.posts_by_day.6'))->toMatchArray([
            'date' => '2026-09-10',
            'count' => 1,
            'published' => 0,
            'failed' => 1,
        ]);
});

it('uses an inclusive custom range in the requested timezone across DST', function () {
    $rawKey = 'ptsl_live_13131313131313131313';
    $key = WorkspaceApiKey::factory()->create([
        'key_hash' => hash('sha256', $rawKey),
        'scopes' => ['analytics:read'],
    ]);
    $account = Channel::factory()->create(['workspace_id' => $key->workspace_id]);

    foreach ([
        '2026-03-27 23:30:00',
        '2026-03-29 21:59:00',
    ] as $createdAt) {
        Post::factory()->forChannel($account, ['status' => 'pending'])->create([
            'user_id' => $key->created_by,
            'workspace_id' => $key->workspace_id,
            'created_at' => CarbonImmutable::parse($createdAt, 'UTC'),
        ]);
    }
    Post::factory()->forChannel($account, ['status' => 'pending'])->create([
        'user_id' => $key->created_by,
        'workspace_id' => $key->workspace_id,
        'created_at' => CarbonImmutable::parse('2026-03-29 22:30:00', 'UTC'),
    ]);

    $response = $this->withToken($rawKey)
        ->getJson("/api/v1/workspaces/{$key->workspace_id}/analytics?period=custom&from=2026-03-28&to=2026-03-29&timezone=Europe%2FBerlin")
        ->assertOk()
        ->assertJsonPath('data.overview.total_posts', 2);

    expect($response->json('data.timeline.posts_by_day'))->toEqual([
        ['date' => '2026-03-28', 'count' => 1, 'published' => 0, 'failed' => 0],
        ['date' => '2026-03-29', 'count' => 1, 'published' => 0, 'failed' => 0],
    ]);
});

it('requires the analytics scope and validates the requested period', function () {
    $rawKey = 'ptsl_live_14141414141414141414';
    $key = WorkspaceApiKey::factory()->create([
        'key_hash' => hash('sha256', $rawKey),
        'scopes' => ['posts:read'],
    ]);

    $this->withToken($rawKey)
        ->getJson("/api/v1/workspaces/{$key->workspace_id}/analytics?period=7d")
        ->assertForbidden();

    $key->update(['scopes' => ['analytics:read']]);

    $this->withToken($rawKey)
        ->getJson("/api/v1/workspaces/{$key->workspace_id}/analytics?period=all")
        ->assertUnprocessable();
});

it('conceals analytics for a workspace outside the API key scope', function () {
    $rawKey = 'ptsl_live_15151515151515151515';
    $key = WorkspaceApiKey::factory()->create([
        'key_hash' => hash('sha256', $rawKey),
        'scopes' => ['analytics:read'],
    ]);
    $foreign = Channel::factory()->create();

    $this->withToken($rawKey)
        ->getJson("/api/v1/workspaces/{$foreign->workspace_id}/analytics?period=7d")
        ->assertNotFound();
});

it('aggregates more than ten thousand posts without an application row cap', function () {
    $rawKey = 'ptsl_live_18181818181818181818';
    $key = WorkspaceApiKey::factory()->create([
        'key_hash' => hash('sha256', $rawKey),
        'scopes' => ['analytics:read'],
    ]);
    $account = Channel::factory()->create(['workspace_id' => $key->workspace_id]);
    $createdAt = CarbonImmutable::parse('2026-09-10 08:00:00', 'UTC');

    foreach (array_chunk(array_map(fn (): array => [
        'id' => (string) Str::uuid(),
        'user_id' => $key->created_by,
        'workspace_id' => $key->workspace_id,
        'content' => 'Analytics row',
        'media_urls' => '[]',
        'status' => 'draft',
        'scheduled_for' => null,
        'published_at' => null,
        'created_at' => $createdAt,
        'updated_at' => $createdAt,
    ], range(1, 10001)), 500) as $rows) {
        DB::table('posts')->insert($rows);
    }

    $this->withToken($rawKey)
        ->getJson("/api/v1/workspaces/{$key->workspace_id}/analytics?period=7d")
        ->assertOk()
        ->assertJsonPath('data.overview.total_posts', 10001);
});
