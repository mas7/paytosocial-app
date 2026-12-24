<?php

use App\Modules\Publishing\Models\Post;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, LazilyRefreshDatabase::class);

it('scopes posts by workspace and created date range', function () {
    $member = WorkspaceMember::factory()->create();
    $inside = Post::factory()->create([
        'workspace_id' => $member->workspace_id,
        'created_at' => CarbonImmutable::parse('2026-09-05 12:00:00', 'UTC'),
    ]);
    Post::factory()->create([
        'workspace_id' => $member->workspace_id,
        'created_at' => CarbonImmutable::parse('2026-09-07 12:00:00', 'UTC'),
    ]);
    Post::factory()->create([
        'created_at' => CarbonImmutable::parse('2026-09-05 12:00:00', 'UTC'),
    ]);

    $ids = Post::query()
        ->forWorkspace($member->workspace_id)
        ->createdBetween(
            CarbonImmutable::parse('2026-09-05 00:00:00', 'UTC'),
            CarbonImmutable::parse('2026-09-06 23:59:59', 'UTC'),
        )
        ->pluck('id')
        ->all();

    expect($ids)->toBe([$inside->id]);
});
