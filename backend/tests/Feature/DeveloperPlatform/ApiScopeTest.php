<?php

use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Route::middleware(['api', 'api.key', 'api.scope:posts:read,accounts:read'])
        ->get('/api/v1/testing/scoped-key', fn () => [
            'principal' => request()->attributes->get('principal_type'),
            'has_user' => request()->user() !== null,
        ]);
});

it('requires every declared API scope and updates last use', function () {
    $rawKey = 'ptsl_live_55555555555555555555';
    $apiKey = WorkspaceApiKey::factory()->create([
        'key_hash' => hash('sha256', $rawKey),
        'scopes' => ['posts:read', 'accounts:read'],
        'last_used_at' => null,
    ]);

    $this->withToken($rawKey)->getJson('/api/v1/testing/scoped-key')
        ->assertOk()->assertJson(['principal' => 'api_key', 'has_user' => false]);

    expect($apiKey->refresh()->last_used_at)->not->toBeNull();
});

it('returns 403 when any declared API scope is missing', function () {
    $rawKey = 'ptsl_live_66666666666666666666';
    WorkspaceApiKey::factory()->create([
        'key_hash' => hash('sha256', $rawKey),
        'scopes' => ['posts:read'],
    ]);

    $this->withToken($rawKey)->getJson('/api/v1/testing/scoped-key')
        ->assertForbidden()
        ->assertJsonPath('error.code', 'FORBIDDEN');
});

it('treats admin as a wildcard only within API-key scopes', function () {
    $rawKey = 'ptsl_live_77777777777777777777';
    $creator = User::factory()->create();
    $apiKey = WorkspaceApiKey::factory()->create([
        'created_by' => $creator->id,
        'key_hash' => hash('sha256', $rawKey),
        'scopes' => ['admin'],
    ]);

    $this->withToken($rawKey)->getJson('/api/v1/testing/scoped-key')
        ->assertOk()->assertJson(['principal' => 'api_key', 'has_user' => false]);
    $this->withToken($rawKey)->getJson('/api/v1/admin/users')->assertUnauthorized();
    $this->withToken($rawKey)->getJson("/api/v1/workspaces/{$apiKey->workspace_id}")->assertUnauthorized();
});

it('does not allow a human session to satisfy API-key authentication', function () {
    $this->actingAs(User::factory()->create())->getJson('/api/v1/testing/scoped-key')
        ->assertUnauthorized()->assertJsonPath('error.code', 'UNAUTHENTICATED');
});

it('rejects a valid API key when a human session is also authenticated', function () {
    $rawKey = 'ptsl_live_00000000000000000001';
    WorkspaceApiKey::factory()->create([
        'key_hash' => hash('sha256', $rawKey),
        'scopes' => ['admin'],
    ]);

    $this->actingAs(User::factory()->create())->withToken($rawKey)
        ->getJson('/api/v1/testing/scoped-key')
        ->assertUnauthorized()->assertJsonPath('error.code', 'UNAUTHENTICATED');
});

it('accepts each preserved API scope through middleware', function (string $scope) {
    $rawKey = 'ptsl_live_99999999999999999999';
    WorkspaceApiKey::factory()->create([
        'key_hash' => hash('sha256', $rawKey),
        'scopes' => [$scope],
    ]);
    Route::middleware(['api', 'api.key', "api.scope:{$scope}"])
        ->get('/api/v1/testing/preserved-scope', fn () => response()->noContent());

    $this->withToken($rawKey)->getJson('/api/v1/testing/preserved-scope')->assertNoContent();
})->with([
    'posts:read',
    'posts:write',
    'accounts:read',
    'accounts:write',
    'media:read',
    'media:write',
    'webhooks:read',
    'webhooks:write',
    'billing:read',
    'workspaces:read',
    'workspaces:write',
    'admin',
]);
