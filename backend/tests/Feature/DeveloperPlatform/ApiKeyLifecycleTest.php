<?php

use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Identity\Actions\DeleteAccount;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Route::middleware(['api', 'api.key'])->get('/api/v1/testing/api-key-principal', fn () => [
        'workspace_id' => request()->attributes->get('workspace_id'),
    ]);
});

it('returns a raw key once and stores only its SHA-256 digest', function () {
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);

    $response = $this->actingAs($owner->user)->postJson("/api/v1/workspaces/{$owner->workspace_id}/api-keys", [
        'name' => 'Production integration',
        'scopes' => ['posts:read', 'posts:write'],
        'ip_whitelist' => ['203.0.113.10', '2001:db8::1'],
    ])->assertCreated()
        ->assertJsonPath('data.name', 'Production integration')
        ->assertJsonPath('data.scopes', ['posts:read', 'posts:write'])
        ->assertJsonMissingPath('data.environment')
        ->assertJsonMissingPath('data.key_hash');

    $rawKey = $response->json('raw_key');
    expect($rawKey)->toBeString()->toMatch('/^ptsl_live_[A-Za-z0-9]{20}$/');

    $apiKey = WorkspaceApiKey::sole();
    expect($apiKey->key_hash)->toBe(hash('sha256', $rawKey))
        ->and($apiKey->key_hash)->not->toContain($rawKey)
        ->and($apiKey->key_prefix)->toBe(substr($rawKey, 0, 8))
        ->and($apiKey->created_by)->toBe($owner->user_id);
    $response->assertJsonPath('data.key_prefix', substr($rawKey, 0, 8));

    $this->actingAs($owner->user)->getJson("/api/v1/workspaces/{$owner->workspace_id}/api-keys")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonMissingPath('data.0.key_hash')
        ->assertJsonMissingPath('data.0.raw_key');
});

it('allows only owners and admins to create credentials', function (string $role, int $status) {
    $member = WorkspaceMember::factory()->create(['role' => $role]);

    $response = $this->actingAs($member->user)->postJson("/api/v1/workspaces/{$member->workspace_id}/api-keys", [
        'name' => 'Automation',
        'scopes' => ['posts:read'],
    ])->assertStatus($status);

    expect(WorkspaceApiKey::count())->toBe($status === 201 ? 1 : 0);
    if ($status === 403) {
        $response->assertJsonPath('error.code', 'FORBIDDEN');
    }
})->with([
    'owner' => ['owner', 201],
    'admin' => ['admin', 201],
    'member' => ['member', 403],
    'viewer' => ['viewer', 403],
]);

it('returns 422 for invalid credential input without writing', function (array $override, string $field, string $message) {
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $payload = array_merge([
        'name' => 'Automation',
        'scopes' => ['posts:read'],
    ], $override);

    $this->actingAs($owner->user)->postJson("/api/v1/workspaces/{$owner->workspace_id}/api-keys", $payload)
        ->assertUnprocessable()
        ->assertJsonPath('error.details.errors', fn (array $errors): bool => $errors[$field][0] === $message);

    $this->assertDatabaseCount('workspace_api_keys', 0);
})->with([
    'blank name' => [['name' => ''], 'name', 'The name field is required.'],
    'missing scopes' => [['scopes' => []], 'scopes', 'The scopes field is required.'],
    'unknown scope' => [['scopes' => ['platform.users.view']], 'scopes.0', 'The selected scopes.0 is invalid.'],
    'past expiry' => [['expires_at' => '2020-01-01T00:00:00Z'], 'expires_at', 'The expires at field must be a date after now.'],
    'CIDR instead of exact IP' => [['ip_whitelist' => ['203.0.113.0/24']], 'ip_whitelist.0', 'The ip_whitelist.0 field must be a valid IP address.'],
]);

it('enforces unique names within each workspace', function () {
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $payload = ['name' => 'Automation', 'scopes' => ['posts:read']];

    $this->actingAs($owner->user)->postJson("/api/v1/workspaces/{$owner->workspace_id}/api-keys", $payload)->assertCreated();
    $this->actingAs($owner->user)->postJson("/api/v1/workspaces/{$owner->workspace_id}/api-keys", $payload)
        ->assertUnprocessable()
        ->assertJsonPath('error.details.errors.name.0', 'The name has already been taken.');

    $this->assertDatabaseCount('workspace_api_keys', 1);
});

it('authorizes before workspace-specific validation for members', function (string $name) {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    WorkspaceApiKey::factory()->create([
        'workspace_id' => $member->workspace_id,
        'name' => 'Private integration',
    ]);

    $this->actingAs($member->user)->postJson("/api/v1/workspaces/{$member->workspace_id}/api-keys", [
        'name' => $name,
        'scopes' => ['posts:read'],
    ])->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');

    $this->assertDatabaseCount('workspace_api_keys', 1);
})->with([
    'existing name' => 'Private integration',
    'unused name' => 'Unknown integration',
]);

it('conceals and preserves credentials from another workspace during revocation', function () {
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $foreign = WorkspaceMember::factory()->create(['role' => 'owner']);
    $apiKey = WorkspaceApiKey::factory()->create(['workspace_id' => $foreign->workspace_id]);

    $this->actingAs($owner->user)
        ->postJson("/api/v1/workspaces/{$owner->workspace_id}/api-keys/{$apiKey->id}/revoke")
        ->assertNotFound()->assertJsonPath('error.code', 'NOT_FOUND');

    $this->assertDatabaseHas('workspace_api_keys', ['id' => $apiKey->id, 'status' => 'active']);
});

it('returns 404 for a malformed credential identifier', function () {
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);

    $this->actingAs($owner->user)
        ->postJson("/api/v1/workspaces/{$owner->workspace_id}/api-keys/not-a-uuid/revoke")
        ->assertNotFound()->assertJsonPath('error.code', 'NOT_FOUND');
});

it('forbids members from listing credential metadata', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    WorkspaceApiKey::factory()->create(['workspace_id' => $member->workspace_id]);

    $this->actingAs($member->user)->getJson("/api/v1/workspaces/{$member->workspace_id}/api-keys")
        ->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');
});

it('allows admins and forbids members from revoking credentials', function (string $role, int $status) {
    $actor = WorkspaceMember::factory()->create(['role' => $role]);
    $apiKey = WorkspaceApiKey::factory()->create(['workspace_id' => $actor->workspace_id]);

    $this->actingAs($actor->user)
        ->postJson("/api/v1/workspaces/{$actor->workspace_id}/api-keys/{$apiKey->id}/revoke")
        ->assertStatus($status);

    $this->assertDatabaseHas('workspace_api_keys', [
        'id' => $apiKey->id,
        'status' => $status === 204 ? 'revoked' : 'active',
    ]);
})->with([
    'admin' => ['admin', 204],
    'member' => ['member', 403],
    'viewer' => ['viewer', 403],
]);

it('revokes a credential immediately', function () {
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $rawKey = 'ptsl_live_AbCdEfGhIjKlMnOpQrSt';
    $apiKey = WorkspaceApiKey::factory()->create([
        'workspace_id' => $owner->workspace_id,
        'created_by' => $owner->user_id,
        'key_hash' => hash('sha256', $rawKey),
    ]);

    $this->withToken($rawKey)->getJson('/api/v1/testing/api-key-principal')->assertOk();
    $this->actingAs($owner->user)
        ->postJson("/api/v1/workspaces/{$owner->workspace_id}/api-keys/{$apiKey->id}/revoke")
        ->assertNoContent();
    $this->withToken($rawKey)->getJson('/api/v1/testing/api-key-principal')
        ->assertUnauthorized()->assertJsonPath('error.code', 'UNAUTHENTICATED');

    $this->assertDatabaseHas('workspace_api_keys', ['id' => $apiKey->id, 'status' => 'revoked']);
});

it('keeps a workspace credential valid after its creator is deleted', function () {
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $creator = WorkspaceMember::factory()->create(['workspace_id' => $owner->workspace_id, 'role' => 'admin']);
    $rawKey = 'ptsl_live_ZyXwVuTsRqPoNmLkJiHg';
    $apiKey = WorkspaceApiKey::factory()->create([
        'workspace_id' => $owner->workspace_id,
        'created_by' => $creator->user_id,
        'key_hash' => hash('sha256', $rawKey),
    ]);

    app(DeleteAccount::class)->execute($creator->user);

    $this->assertDatabaseHas('workspace_api_keys', ['id' => $apiKey->id, 'created_by' => null]);
    $this->withToken($rawKey)->getJson('/api/v1/testing/api-key-principal')
        ->assertOk()->assertJsonPath('workspace_id', $owner->workspace_id);
});

it('returns the same 401 for unknown, malformed, revoked, expired, and IP-restricted credentials', function (string $rawKey, array $attributes, string $clientIp) {
    if ($attributes !== []) {
        WorkspaceApiKey::factory()->create(array_merge($attributes, ['key_hash' => hash('sha256', $rawKey)]));
    }

    $this->withServerVariables(['REMOTE_ADDR' => $clientIp])->withToken($rawKey)
        ->getJson('/api/v1/testing/api-key-principal')
        ->assertUnauthorized()
        ->assertJsonPath('error.type', 'authentication_error')
        ->assertJsonPath('error.code', 'UNAUTHENTICATED')
        ->assertJsonPath('error.message', 'Unauthenticated.');
})->with([
    'unknown' => ['ptsl_live_00000000000000000000', [], '127.0.0.1'],
    'malformed' => ['ptsl_live_too-short', [], '127.0.0.1'],
    'revoked' => ['ptsl_live_11111111111111111111', ['status' => 'revoked'], '127.0.0.1'],
    'expired' => ['ptsl_live_22222222222222222222', ['expires_at' => '2020-01-01T00:00:00Z'], '127.0.0.1'],
    'IP-restricted' => ['ptsl_live_33333333333333333333', ['ip_whitelist' => ['203.0.113.10']], '203.0.113.11'],
    'retired test prefix' => ['ptsl_test_44444444444444444444', ['status' => 'active'], '127.0.0.1'],
]);
