<?php

use App\Modules\Publishing\Models\Post;
use App\Modules\Publishing\Queries\HomeDashboard;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(LazilyRefreshDatabase::class);

it('returns dashboard counts and upcoming posts without exposing tokens', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'viewer']);
    $channel = Channel::factory()->connected(['access_token' => 'secret-token'], ['access_token' => 'page-secret-token'])->create(['workspace_id' => $member->workspace_id]);
    Post::factory()->forChannel($channel)->create(['workspace_id' => $member->workspace_id, 'status' => 'scheduled', 'scheduled_for' => now()->addDay()]);
    Post::factory()->forChannel($channel)->create(['workspace_id' => $member->workspace_id, 'status' => 'published', 'published_at' => now()]);

    $response = $this->actingAs($member->user)->getJson("/api/v1/workspaces/{$member->workspace_id}/home")
        ->assertOk()->assertJsonPath('summary.scheduled', 1)->assertJsonPath('summary.published', 1)
        ->assertJsonPath('channels.0.id', $channel->id);
    expect($response->getContent())->not->toContain('secret-token', 'page-secret-token');
});

it('keeps home query count bounded as post rows grow', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'viewer']);
    $channel = Channel::factory()->create(['workspace_id' => $member->workspace_id]);
    Post::factory()->count(50)->forChannel($channel)->create(['workspace_id' => $member->workspace_id]);
    $queries = 0;
    DB::listen(static function () use (&$queries): void {
        $queries++;
    });

    app(HomeDashboard::class)->execute($member->workspace);

    expect($queries)->toBeLessThan(12);
});
