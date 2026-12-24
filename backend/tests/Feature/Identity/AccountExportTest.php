<?php

use App\Modules\Assistant\Models\AssistantConversation;
use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Identity\Models\UserPreference;
use App\Modules\Publishing\Models\Post;
use App\Modules\Publishing\Models\PublishingTarget;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\Templates\Models\PostTemplate;
use App\Modules\Webhooks\Models\Webhook;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->freezeSecond();
    $this->owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $this->owner->workspace->forceFill(['name' => 'Acme'])->save();
    $this->owner->user->forceFill(['name' => 'Olivia Owner', 'email' => 'olivia@example.com'])->save();
    $this->colleague = WorkspaceMember::factory()->create(['workspace_id' => $this->owner->workspace_id, 'role' => 'member']);
    $this->colleague->user->forceFill(['name' => 'Cal Colleague', 'email' => 'cal@example.com'])->save();

    $this->account = Channel::factory()
        ->connected(['provider' => 'x', 'name' => 'Acme Team', 'access_token' => 'access-token-secret', 'refresh_token' => 'refresh-token-secret'], ['access_token' => 'channel-token-secret'])
        ->create([
            'workspace_id' => $this->owner->workspace_id,
            'platform' => 'twitter',
            'handle' => 'acme',
            'name' => 'Acme',
        ]);
    $post = Post::factory()->create(['workspace_id' => $this->owner->workspace_id, 'user_id' => $this->colleague->user_id, 'content' => 'Launch day']);
    PublishingTarget::factory()->create(['post_id' => $post->id, 'channel_id' => $this->account->id, 'status' => 'published'])
        ->forceFill(['external_url' => 'https://x.com/acme/status/1'])->save();
    PostTemplate::factory()->create(['workspace_id' => $this->owner->workspace_id, 'created_by' => $this->owner->user_id, 'name' => 'Weekly tip', 'content' => 'This week: [tip]']);
    Webhook::factory()->create(['workspace_id' => $this->owner->workspace_id, 'url' => 'https://hooks.example.com/in', 'secret' => 'whsec_top_secret']);
    WorkspaceApiKey::factory()->create(['workspace_id' => $this->owner->workspace_id, 'created_by' => $this->owner->user_id, 'name' => 'Zapier', 'key_hash' => 'hash-should-not-leak']);
    UserPreference::factory()->create(['user_id' => $this->owner->user_id, 'timezone' => 'Asia/Dubai']);
    $conversation = AssistantConversation::factory()->create(['workspace_id' => $this->owner->workspace_id, 'user_id' => $this->owner->user_id, 'title' => 'Q3 plan']);
    $conversation->messages()->create(['role' => 'user', 'content' => 'Draft the Q3 post']);
});

it('downloads everything an owner holds as one JSON file without secrets', function () {
    $response = $this->actingAs($this->owner->user)->get('/api/v1/me/export')
        ->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename="paytosocial-export-'.now()->toDateString().'.json"');

    $export = json_decode($response->getContent(), true);
    $workspace = $export['workspaces'][0];

    expect($export['account'])->toMatchArray(['name' => 'Olivia Owner', 'email' => 'olivia@example.com'])
        ->and($export['preferences']['timezone'])->toBe('Asia/Dubai')
        ->and($workspace)->toMatchArray(['name' => 'Acme', 'role' => 'owner'])
        ->and($workspace['posts'][0]['content'])->toBe('Launch day')
        ->and($workspace['posts'][0]['targets'][0])->toMatchArray(['platform' => 'twitter', 'status' => 'published', 'external_url' => 'https://x.com/acme/status/1'])
        ->and($workspace['templates'][0]['name'])->toBe('Weekly tip')
        ->and(collect($workspace['members'])->pluck('email')->sort()->values()->all())->toBe(['cal@example.com', 'olivia@example.com'])
        ->and($workspace['connections'][0])->toMatchArray(['provider' => 'x', 'name' => 'Acme Team', 'status' => 'active'])
        ->and($workspace['channels'][0])->toMatchArray(['platform' => 'twitter', 'kind' => 'profile', 'name' => 'Acme', 'handle' => 'acme', 'removed_at' => null])
        ->and($workspace)->not->toHaveKey('social_accounts')
        ->and($workspace['webhooks'][0]['url'])->toBe('https://hooks.example.com/in')
        ->and($workspace['api_keys'][0]['name'])->toBe('Zapier')
        ->and($export['assistant_conversations'][0]['messages'][0]['content'])->toBe('Draft the Q3 post');

    expect($response->getContent())->not->toContain('access-token-secret', 'refresh-token-secret', 'channel-token-secret', 'access_token', 'whsec_top_secret', 'hash-should-not-leak', 'password');
});

it('gives a member only their own posts from a workspace they do not own', function () {
    Post::factory()->create(['workspace_id' => $this->owner->workspace_id, 'user_id' => $this->owner->user_id, 'content' => 'Owner only']);

    $export = $this->actingAs($this->colleague->user)->getJson('/api/v1/me/export')->assertOk()->json();
    $workspace = $export['workspaces'][0];

    expect($workspace)->toMatchArray(['name' => 'Acme', 'role' => 'member'])
        ->and(collect($workspace['posts'])->pluck('content')->all())->toBe(['Launch day'])
        ->and($workspace)->not->toHaveKeys(['members', 'social_accounts', 'webhooks', 'api_keys'])
        ->and($export['assistant_conversations'])->toBe([]);
});

it('works after the trial has ended and requires sign-in', function () {
    $this->owner->user->forceFill(['trial_ends_at' => now()->subMonth()])->save();

    $this->actingAs($this->owner->user)->getJson('/api/v1/me/export')->assertOk();

    auth()->forgetGuards();
    $this->app['auth']->guard('web')->logout();
    $this->getJson('/api/v1/me/export')->assertUnauthorized();
});
