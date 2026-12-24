<?php

use App\Modules\DeveloperPlatform\Http\Middleware\AuthenticateApiKey;
use App\Modules\DeveloperPlatform\Http\Middleware\RequireApiScope;
use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Publishing\Models\Post;
use App\Modules\SocialAccounts\Models\Channel;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('returns provider-neutral post performance without billing or fake engagement data', function () {
    $rawKey = 'ptsl_live_16161616161616161616';
    $key = WorkspaceApiKey::factory()->create([
        'key_hash' => hash('sha256', $rawKey),
        'scopes' => ['posts:read'],
    ]);
    $account = Channel::factory()->create([
        'workspace_id' => $key->workspace_id,
        'platform' => 'linkedin',
    ]);
    $post = Post::factory()->forChannel($account, [
        'status' => 'published',
        'published_at' => CarbonImmutable::parse('2026-09-10 10:01:30', 'UTC'),
        'external_post_id' => 'remote-123',
        'external_url' => 'https://www.linkedin.com/feed/update/remote-123',
        'attempts' => 1,
    ])->create([
        'user_id' => $key->created_by,
        'workspace_id' => $key->workspace_id,
        'status' => 'published',
        'scheduled_for' => CarbonImmutable::parse('2026-09-10 10:00:00', 'UTC'),
        'published_at' => CarbonImmutable::parse('2026-09-10 10:01:30', 'UTC'),
    ]);

    $response = $this->withToken($rawKey)
        ->getJson("/api/v1/posts/{$post->id}/analytics")
        ->assertOk()
        ->assertJsonPath('data.post_id', $post->id)
        ->assertJsonPath('data.targets.0.platform', 'linkedin')
        ->assertJsonPath('data.status', 'published')
        ->assertJsonPath('data.targets.0.external_post_id', 'remote-123')
        ->assertJsonPath('data.performance.time_to_publish', 90)
        ->assertJsonPath('data.performance.publishing_attempts', 1)
        ->assertJsonPath('data.metrics.views', null)
        ->assertJsonPath('data.metrics.engagement_rate', null);

    expect($response->json('data'))->not->toHaveKey('payment_amount')
        ->and($response->json('data.performance'))->not->toHaveKey('payment_amount')
        ->and($response->getContent())->not->toContain('payment_status');
});

it('returns not found for a post in another workspace', function () {
    $rawKey = 'ptsl_live_17171717171717171717';
    $key = WorkspaceApiKey::factory()->create([
        'key_hash' => hash('sha256', $rawKey),
        'scopes' => ['posts:read'],
    ]);
    $foreignPost = Post::factory()->create();

    $this->withToken($rawKey)
        ->getJson("/api/v1/posts/{$foreignPost->id}/analytics")
        ->assertNotFound()
        ->assertJsonPath('error.type', 'not_found_error')
        ->assertJsonPath('error.code', 'NOT_FOUND');
});

it('returns the unified authorization response when the api context is missing', function () {
    $post = Post::factory()->create();

    $this->withoutMiddleware([AuthenticateApiKey::class, RequireApiScope::class])
        ->getJson("/api/v1/posts/{$post->id}/analytics")
        ->assertForbidden()
        ->assertJsonPath('error.type', 'authorization_error')
        ->assertJsonPath('error.code', 'FORBIDDEN');
});
