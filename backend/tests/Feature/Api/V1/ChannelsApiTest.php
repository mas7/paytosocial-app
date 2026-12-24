<?php

use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Publishing\Models\Post;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\SocialConnection;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

function channelsApiKey(array $scopes = ['accounts:read']): array
{
    $rawKey = 'ptsl_live_30303030303030303030';
    $apiKey = WorkspaceApiKey::factory()->create(['key_hash' => hash('sha256', $rawKey), 'scopes' => $scopes]);

    return [$rawKey, $apiKey];
}

it('lists the API key workspace\'s channels only, without tokens', function () {
    [$rawKey, $apiKey] = channelsApiKey();
    $channel = Channel::factory()
        ->connected(['access_token' => 'user-secret', 'refresh_token' => 'refresh-secret'], ['access_token' => 'page-secret'])
        ->create(['workspace_id' => $apiKey->workspace_id, 'platform' => 'facebook']);
    $removed = Channel::factory()->create(['workspace_id' => $apiKey->workspace_id]);
    $removed->delete();
    $foreign = Channel::factory()->create();

    $response = $this->withToken($rawKey)->getJson('/api/v1/channels')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.channels.0.id', $channel->id)
        ->assertJsonPath('data.channels.0.platform', 'facebook')
        ->assertJsonPath('data.channels.0.kind', 'page');

    expect($response->getContent())->not->toContain('user-secret', 'refresh-secret', 'page-secret', $foreign->id, $removed->id);
});

it('requires the accounts:read scope', function () {
    $this->getJson('/api/v1/channels')->assertUnauthorized();
    [$rawKey] = channelsApiKey(['posts:read']);

    $this->withToken($rawKey)->getJson('/api/v1/channels')->assertForbidden();
});

it('no longer serves the accounts list', function () {
    [$rawKey] = channelsApiKey();

    $this->withToken($rawKey)->getJson('/api/v1/accounts')->assertNotFound();
});

it('tells API clients how many scheduled posts go to unhealthy channels', function () {
    [$rawKey, $apiKey] = channelsApiKey();
    $login = SocialConnection::factory()->create(['workspace_id' => $apiKey->workspace_id, 'provider' => 'x', 'status' => 'needs_reconnect']);
    $needsReconnect = Channel::factory()->viaConnection($login)->create(['workspace_id' => $apiKey->workspace_id, 'platform' => 'twitter']);
    $lost = Channel::factory()->create(['workspace_id' => $apiKey->workspace_id, 'platform' => 'linkedin', 'status' => 'lost_access']);
    $scheduled = ['workspace_id' => $apiKey->workspace_id, 'status' => 'scheduled', 'scheduled_for' => now()->addDay()];
    Post::factory()->forChannel($needsReconnect)->forChannel($lost)->create($scheduled);
    Post::factory()->forChannel($lost)->create($scheduled);
    Post::factory()->forChannel($needsReconnect)->create(['workspace_id' => $apiKey->workspace_id]);
    $foreign = Channel::factory()->create(['platform' => 'linkedin', 'status' => 'lost_access']);
    Post::factory()->forChannel($foreign)->create(['workspace_id' => $foreign->workspace_id, 'status' => 'scheduled', 'scheduled_for' => now()->addDay()]);

    $this->withToken($rawKey)->getJson('/api/v1/channels')
        ->assertOk()
        ->assertJsonPath('data.unhealthy_scheduled_posts', ['needs_reconnect' => 1, 'lost_access' => 2])
        ->assertJsonPath('data.channels.0.scheduled_posts', fn (int $count): bool => $count >= 1);
});
