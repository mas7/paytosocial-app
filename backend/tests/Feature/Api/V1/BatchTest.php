<?php

use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Publishing\Actions\DeletePost;
use App\Modules\SocialAccounts\Models\Channel;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('executes sequential post operations with independent results', function () {
    $rawKey = 'ptsl_live_40404040404040404040';
    $key = WorkspaceApiKey::factory()->create(['key_hash' => hash('sha256', $rawKey), 'scopes' => ['posts:write']]);
    $account = Channel::factory()->create(['workspace_id' => $key->workspace_id]);

    $response = $this->withToken($rawKey)->postJson('/api/v1/batch', ['operations' => [
        ['method' => 'POST', 'path' => '/v1/posts', 'id' => 'create', 'body' => ['content' => 'Batch', 'targets' => [['channel_id' => $account->id]]]],
        ['method' => 'DELETE', 'path' => '/v1/unsupported', 'id' => 'bad'],
    ]])->assertOk()->assertJsonPath('data.summary.total', 2)->assertJsonPath('data.summary.succeeded', 1)->assertJsonPath('data.summary.failed', 1);

    expect($response->json('data.results.0.id'))->toBe('create')
        ->and($response->json('data.results.1.id'))->toBe('bad');
});

it('rejects batches over one hundred operations', function () {
    $rawKey = 'ptsl_live_50505050505050505050';
    WorkspaceApiKey::factory()->create(['key_hash' => hash('sha256', $rawKey), 'scopes' => ['posts:write']]);

    $this->withToken($rawKey)->postJson('/api/v1/batch', ['operations' => array_fill(0, 101, ['method' => 'DELETE', 'path' => '/v1/posts/'.fake()->uuid()])])
        ->assertUnprocessable();
});

it('reports a missing post like the single-post endpoint does', function () {
    $rawKey = 'ptsl_live_60606060606060606060';
    WorkspaceApiKey::factory()->create(['key_hash' => hash('sha256', $rawKey), 'scopes' => ['posts:write']]);

    $this->withToken($rawKey)->postJson('/api/v1/batch', ['operations' => [
        ['method' => 'DELETE', 'path' => '/v1/posts/'.fake()->uuid(), 'id' => 'missing'],
    ]])->assertOk()
        ->assertJsonPath('data.results.0.status', 404)
        ->assertJsonPath('data.results.0.error', ['type' => 'not_found_error', 'message' => 'Resource not found.', 'code' => 'NOT_FOUND']);
});

it('hides unexpected failure details from batch results', function () {
    $rawKey = 'ptsl_live_70707070707070707070';
    WorkspaceApiKey::factory()->create(['key_hash' => hash('sha256', $rawKey), 'scopes' => ['posts:write']]);
    $this->mock(DeletePost::class)->shouldReceive('execute')->andThrow(new RuntimeException('SQLSTATE[XX000]: internal table detail'));

    $this->withToken($rawKey)->postJson('/api/v1/batch', ['operations' => [
        ['method' => 'DELETE', 'path' => '/v1/posts/'.fake()->uuid(), 'id' => 'boom'],
    ]])->assertOk()
        ->assertJsonPath('data.results.0.status', 500)
        ->assertJsonPath('data.results.0.error', ['type' => 'server_error', 'message' => 'An unexpected error occurred. Please try again later.', 'code' => 'INTERNAL_ERROR']);
});
