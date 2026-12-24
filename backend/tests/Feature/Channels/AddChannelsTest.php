<?php

use App\Modules\SocialAccounts\Enums\ChannelKind;
use App\Modules\SocialAccounts\Enums\ChannelStatus;
use App\Modules\SocialAccounts\Events\ChannelAdded;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\ChannelOfficial;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Http::fake([
        'graph.facebook.com/v21.0/me/accounts*' => ['data' => [
            ['id' => 'page-1', 'name' => 'Corner Bakery', 'username' => 'cornerbakery', 'picture' => ['data' => ['url' => 'https://cdn.test/bakery.jpg']], 'access_token' => 'page-1-token', 'tasks' => ['CREATE_CONTENT']],
            ['id' => 'page-2', 'name' => 'Read Only Page', 'access_token' => 'page-2-token', 'tasks' => ['ANALYZE']],
        ]],
        'graph.facebook.com/v21.0/me/businesses*' => ['data' => []],
    ]);
    $this->member = WorkspaceMember::factory()->create(['role' => 'member']);
    $this->connection = SocialConnection::factory()->create([
        'workspace_id' => $this->member->workspace_id,
        'provider' => 'facebook_login',
        'access_token' => 'user-token',
    ]);
    $this->url = "/api/v1/workspaces/{$this->member->workspace_id}/connections/{$this->connection->id}/channels";
});

it('adds a listed Page as a channel from the provider\'s own data', function () {
    Event::fake([ChannelAdded::class]);

    $response = $this->actingAs($this->member->user)
        ->postJson($this->url, ['platform' => 'facebook', 'external_ids' => ['page-1']])
        ->assertCreated()
        ->assertJsonPath('success', true)
        ->assertJsonCount(1, 'data.channels')
        ->assertJsonPath('data.channels.0.name', 'Corner Bakery')
        ->assertJsonPath('data.channels.0.connection.id', $this->connection->id);

    $channel = Channel::query()->sole();
    $official = ChannelOfficial::query()->sole();
    expect($response->json('data.channels.0.id'))->toBe($channel->id)
        ->and($channel->workspace_id)->toBe($this->member->workspace_id)
        ->and($channel->platform->value)->toBe('facebook')
        ->and($channel->kind)->toBe(ChannelKind::Page)
        ->and($channel->name)->toBe('Corner Bakery')
        ->and($channel->handle)->toBe('cornerbakery')
        ->and($channel->avatar_url)->toBe('https://cdn.test/bakery.jpg')
        ->and($channel->status)->toBe(ChannelStatus::Active)
        ->and($official->external_id)->toBe('page-1')
        ->and($official->connection_id)->toBe($this->connection->id)
        ->and($official->access_token)->toBe('page-1-token')
        ->and($response->getContent())->not->toContain('page-1-token', 'user-token');
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/me/accounts'));
    Event::assertDispatchedTimes(ChannelAdded::class, 1);
});

it('refuses an id the provider did not list, and adds nothing', function () {
    $this->actingAs($this->member->user)
        ->postJson($this->url, ['platform' => 'facebook', 'external_ids' => ['page-1', 'page-from-the-browser']])
        ->assertUnprocessable()
        ->assertJsonPath('error.details.errors', fn (array $errors): bool => array_keys($errors) === ['external_ids.1']);

    expect(Channel::query()->count())->toBe(0);
});

it('refuses a destination that cannot be published to, with its reason', function () {
    $this->actingAs($this->member->user)
        ->postJson($this->url, ['platform' => 'facebook', 'external_ids' => ['page-2']])
        ->assertUnprocessable()
        ->assertJsonPath('error.details.errors', ['external_ids.0' => ['You need the Create content task on this Page']]);

    expect(Channel::query()->count())->toBe(0);
});

it('rejects anything but a platform and ids from the browser', function (array $body) {
    $this->actingAs($this->member->user)
        ->postJson($this->url, $body)
        ->assertUnprocessable();

    expect(Channel::query()->count())->toBe(0);
    Http::assertNothingSent();
})->with([
    'a name' => [['platform' => 'facebook', 'external_ids' => ['page-1'], 'name' => 'Spoofed']],
    'a token' => [['platform' => 'facebook', 'external_ids' => ['page-1'], 'access_token' => 'stolen']],
    'no ids' => [['platform' => 'facebook', 'external_ids' => []]],
    'duplicate ids' => [['platform' => 'facebook', 'external_ids' => ['page-1', 'page-1']]],
    'too many ids' => [['platform' => 'facebook', 'external_ids' => array_map(fn (int $i): string => "page-{$i}", range(1, 51))]],
    'a platform the login cannot yield' => [['platform' => 'twitter', 'external_ids' => ['page-1']]],
]);

it('leaves one channel when an added id is added again', function () {
    Event::fake([ChannelAdded::class]);
    $this->actingAs($this->member->user)->postJson($this->url, ['platform' => 'facebook', 'external_ids' => ['page-1']])->assertCreated();

    $this->actingAs($this->member->user)->postJson($this->url, ['platform' => 'facebook', 'external_ids' => ['page-1']])
        ->assertCreated()
        ->assertJsonCount(1, 'data.channels');

    expect(Channel::query()->count())->toBe(1)
        ->and(ChannelOfficial::query()->count())->toBe(1);
    Event::assertDispatchedTimes(ChannelAdded::class, 1);
});

it('restores a removed channel instead of adding a new one', function () {
    $this->actingAs($this->member->user)->postJson($this->url, ['platform' => 'facebook', 'external_ids' => ['page-1']])->assertCreated();
    $channel = Channel::query()->sole();
    $this->actingAs($this->member->user)->deleteJson("/api/v1/workspaces/{$this->member->workspace_id}/channels/{$channel->id}")->assertOk();

    $this->actingAs($this->member->user)->postJson($this->url, ['platform' => 'facebook', 'external_ids' => ['page-1']])
        ->assertCreated()
        ->assertJsonPath('data.channels.0.id', $channel->id);

    expect(Channel::withTrashed()->count())->toBe(1)
        ->and($channel->fresh()->deleted_at)->toBeNull()
        ->and(ChannelOfficial::query()->findOrFail($channel->id)->access_token)->toBe('page-1-token');
});
