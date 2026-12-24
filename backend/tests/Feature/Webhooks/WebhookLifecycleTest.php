<?php

use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Webhooks\Models\Webhook;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeHostResolver;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    FakeHostResolver::install(['hooks.example.com' => ['93.184.216.34'], 'internal.example.com' => ['10.0.0.5']]);
    $this->owner = WorkspaceMember::factory()->create(['role' => 'owner']);
});

function webhooksUrl(WorkspaceMember $member, string $suffix = ''): string
{
    return "/api/v1/workspaces/{$member->workspace_id}/webhooks{$suffix}";
}

function apiKey(string $workspaceId, array $scopes): string
{
    $raw = 'ptsl_live_'.str_repeat((string) count($scopes), 20);
    WorkspaceApiKey::factory()->create(['workspace_id' => $workspaceId, 'key_hash' => hash('sha256', $raw), 'scopes' => $scopes]);

    return $raw;
}

it('creates a webhook and shows its signing secret only once', function () {
    $created = $this->actingAs($this->owner->user)->postJson(webhooksUrl($this->owner), [
        'url' => 'https://hooks.example.com/paytosocial',
        'events' => ['post.published', 'post.failed'],
    ])->assertCreated()
        ->assertJsonPath('data.url', 'https://hooks.example.com/paytosocial')
        ->assertJsonPath('data.events', ['post.published', 'post.failed'])
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.failure_count', 0);

    $secret = $created->json('data.secret');
    expect($secret)->toStartWith('whsec_')
        ->and(DB::table('webhooks')->value('secret'))->not->toContain(substr($secret, 6))
        ->and(Webhook::query()->firstOrFail()->secret)->toBe($secret);

    $this->actingAs($this->owner->user)->getJson(webhooksUrl($this->owner))
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonMissingPath('data.webhooks.0.secret');
});

it('rejects unknown events and destinations inside private networks', function (array $payload, string $field) {
    $this->actingAs($this->owner->user)->postJson(webhooksUrl($this->owner), [
        'url' => 'https://hooks.example.com/in',
        'events' => ['post.published'],
        ...$payload,
    ])->assertUnprocessable()->assertJsonValidationErrors([$field], 'error.details.errors');
})->with([
    'unknown event' => [['events' => ['post.exploded']], 'events.0'],
    'no events' => [['events' => []], 'events'],
    'legacy token event' => [['events' => ['account.token_expiring']], 'events.0'],
    'private destination' => [['url' => 'https://internal.example.com/in'], 'url'],
    'loopback destination' => [['url' => 'https://127.0.0.1/in'], 'url'],
]);

it('limits a workspace to ten webhooks', function () {
    Webhook::factory()->count(10)->create(['workspace_id' => $this->owner->workspace_id]);

    $this->actingAs($this->owner->user)->postJson(webhooksUrl($this->owner), ['url' => 'https://hooks.example.com/in', 'events' => ['post.created']])
        ->assertUnprocessable()->assertJsonPath('error.code', 'WEBHOOK_LIMIT_REACHED');
});

it('lets owners and admins manage webhooks but not members', function () {
    $member = WorkspaceMember::factory()->create(['workspace_id' => $this->owner->workspace_id, 'role' => 'member']);

    $this->actingAs($member->user)->getJson(webhooksUrl($member))->assertForbidden();
    $this->actingAs($member->user)->postJson(webhooksUrl($member), ['url' => 'https://hooks.example.com/in', 'events' => ['post.created']])->assertForbidden();
});

it('re-enables a failed webhook or a changed URL with a clean failure count', function (array $change) {
    $webhook = Webhook::factory()->create(['workspace_id' => $this->owner->workspace_id, 'status' => 'failed', 'failure_count' => 10]);

    $this->actingAs($this->owner->user)->patchJson(webhooksUrl($this->owner, "/{$webhook->id}"), $change)
        ->assertOk()->assertJsonPath('data.failure_count', 0);
})->with([
    'enabled again' => [['status' => 'active']],
    'new URL' => [['url' => 'https://hooks.example.com/v2']],
]);

it('disables, updates events, and deletes a webhook', function () {
    $webhook = Webhook::factory()->create(['workspace_id' => $this->owner->workspace_id]);

    $this->actingAs($this->owner->user)->patchJson(webhooksUrl($this->owner, "/{$webhook->id}"), ['status' => 'disabled', 'events' => ['post.deleted']])
        ->assertOk()->assertJsonPath('data.status', 'disabled')->assertJsonPath('data.events', ['post.deleted']);
    $this->actingAs($this->owner->user)->deleteJson(webhooksUrl($this->owner, "/{$webhook->id}"))
        ->assertOk()->assertJsonPath('message', 'Webhook deleted successfully');

    expect(Webhook::query()->count())->toBe(0);
});

it('hides webhooks of other workspaces', function () {
    $foreign = Webhook::factory()->create();

    $this->actingAs($this->owner->user)->patchJson(webhooksUrl($this->owner, "/{$foreign->id}"), ['status' => 'disabled'])->assertNotFound();
    $this->actingAs($this->owner->user)->deleteJson(webhooksUrl($this->owner, "/{$foreign->id}"))->assertNotFound();
});

it('manages webhooks through the public API with webhook scopes', function () {
    $write = apiKey($this->owner->workspace_id, ['webhooks:write']);
    $read = apiKey($this->owner->workspace_id, ['webhooks:read', 'posts:read']);

    $id = $this->withToken($write)->postJson('/api/v1/webhooks', ['url' => 'https://hooks.example.com/in', 'events' => ['post.created']])
        ->assertCreated()->assertJsonPath('success', true)->json('data.id');
    $this->withToken($read)->getJson('/api/v1/webhooks')->assertOk()->assertJsonPath('data.total', 1);
    $this->withToken($read)->postJson('/api/v1/webhooks', ['url' => 'https://hooks.example.com/in', 'events' => ['post.created']])->assertForbidden();
    $this->withToken($write)->putJson("/api/v1/webhooks/{$id}", ['status' => 'disabled'])->assertOk()->assertJsonPath('data.status', 'disabled');
    $this->withToken($write)->deleteJson("/api/v1/webhooks/{$id}")->assertOk();
});
