<?php

use App\Modules\Analytics\Queries\WorkspaceAnalytics;
use App\Modules\Publishing\Models\Post;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, LazilyRefreshDatabase::class);

it('aggregates only posts inside the requested workspace and range', function () {
    $member = WorkspaceMember::factory()->create();
    $account = Channel::factory()->create(['workspace_id' => $member->workspace_id]);
    Post::factory()->forChannel($account, ['status' => 'published', 'published_at' => CarbonImmutable::parse('2026-09-05 12:00:00', 'UTC')])->create([
        'user_id' => $member->user_id,
        'workspace_id' => $member->workspace_id,
        'status' => 'published',
        'published_at' => CarbonImmutable::parse('2026-09-05 12:00:00', 'UTC'),
        'created_at' => CarbonImmutable::parse('2026-09-05 11:00:00', 'UTC'),
    ]);
    Post::factory()->create([
        'status' => 'published',
        'published_at' => CarbonImmutable::parse('2026-09-05 12:00:00', 'UTC'),
        'created_at' => CarbonImmutable::parse('2026-09-05 11:00:00', 'UTC'),
    ]);

    $result = app(WorkspaceAnalytics::class)->execute($member->workspace, [
        'period' => 'custom',
        'from' => CarbonImmutable::parse('2026-09-05 00:00:00', 'UTC'),
        'to' => CarbonImmutable::parse('2026-09-05 23:59:59', 'UTC'),
        'timezone' => 'UTC',
    ]);

    expect($result['overview']['total_posts'])->toBe(1)
        ->and($result['overview']['published_posts'])->toBe(1)
        ->and($result['platforms'])->toHaveCount(1)
        ->and($result['timeline']['posts_by_day'])->toBe([
            ['date' => '2026-09-05', 'count' => 1, 'published' => 1, 'failed' => 0],
        ]);
});
