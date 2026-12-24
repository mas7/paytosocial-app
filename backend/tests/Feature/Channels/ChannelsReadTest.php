<?php

use App\Modules\Publishing\Models\Post;
use App\Modules\SocialAccounts\Events\ChannelRemoved;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\ChannelOfficial;
use App\Modules\SocialAccounts\Models\PlatformSetting;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->member = WorkspaceMember::factory()->create(['role' => 'member']);
    $this->url = "/api/v1/workspaces/{$this->member->workspace_id}/channels";
});

it('lists the workspace\'s channels newest first with their login and no tokens', function () {
    $older = Channel::factory()
        ->connected(['name' => 'Dana Rivera', 'provider' => 'facebook_login', 'access_token' => 'user-secret'], ['access_token' => 'page-secret'])
        ->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'facebook', 'name' => 'Corner Bakery', 'created_at' => now()->subDay()]);
    $newer = Channel::factory()->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'linkedin']);
    Channel::factory()->create();
    $connection = SocialConnection::query()->findOrFail(ChannelOfficial::query()->findOrFail($older->id)->connection_id);

    $response = $this->actingAs($this->member->user)->getJson($this->url)->assertOk()->assertJsonPath('success', true);

    expect(collect($response->json('data.channels'))->pluck('id')->all())->toBe([$newer->id, $older->id])
        ->and($response->json('data.channels.1'))->toMatchArray([
            'platform' => 'facebook',
            'kind' => 'page',
            'name' => 'Corner Bakery',
            'status' => 'active',
            'health_status' => 'healthy',
            'last_post_at' => null,
            'connection' => ['id' => $connection->id, 'provider' => 'facebook_login', 'name' => 'Dana Rivera', 'status' => 'active'],
        ])
        ->and(array_keys($response->json('data.channels.1')))->toBe([
            'id', 'platform', 'kind', 'name', 'handle', 'avatar_url', 'status', 'health_status', 'token_expires_at', 'last_post_at', 'scheduled_posts', 'connection', 'created_at',
        ])
        ->and($response->getContent())->not->toContain('user-secret', 'page-secret', 'access_token', 'refresh_token');
});

it('shows a login that needs reconnecting on every channel it reaches, without changing the channels', function () {
    $connection = SocialConnection::factory()->create(['workspace_id' => $this->member->workspace_id, 'provider' => 'facebook_login']);
    $pages = Channel::factory()->count(2)->viaConnection($connection)->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'facebook']);
    $connection->update(['status' => 'needs_reconnect']);

    $channels = $this->actingAs($this->member->user)->getJson($this->url)->assertOk()->json('data.channels');

    expect(collect($channels)->pluck('health_status')->all())->toBe(['needs_attention', 'needs_attention'])
        ->and(collect($channels)->pluck('status')->all())->toBe(['active', 'active'])
        ->and(collect($channels)->pluck('connection.status')->unique()->all())->toBe(['needs_reconnect'])
        ->and($pages->map->fresh()->pluck('status.value')->unique()->all())->toBe(['active']);
});

it('derives health from the channel, its login and its token expiry', function () {
    $this->freezeTime(function () {
        $healthy = Channel::factory()->connected(['access_token_expires_at' => now()->addMonth()])->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'twitter']);
        $expiring = Channel::factory()->connected(['access_token_expires_at' => now()->addDays(2)])->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'twitter']);
        $expired = Channel::factory()->connected(['access_token_expires_at' => now()->subMinute()])->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'twitter']);
        $ownToken = Channel::factory()->connected(['access_token_expires_at' => now()->addDays(2)], ['access_token' => 'page-token', 'token_expires_at' => null])->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'facebook']);
        $lost = Channel::factory()->create(['workspace_id' => $this->member->workspace_id, 'status' => 'lost_access']);

        $health = collect($this->actingAs($this->member->user)->getJson($this->url)->assertOk()->json('data.channels'))->pluck('health_status', 'id');

        expect($health[$healthy->id])->toBe('healthy')
            ->and($health[$expiring->id])->toBe('needs_attention')
            ->and($health[$expired->id])->toBe('disconnected')
            ->and($health[$ownToken->id])->toBe('healthy')
            ->and($health[$lost->id])->toBe('disconnected');
    });
});

it('reports when each channel last published', function () {
    $channel = Channel::factory()->create(['workspace_id' => $this->member->workspace_id]);
    $latestAt = now()->subHour()->startOfSecond();
    Post::factory()->forChannel($channel, ['status' => 'published', 'published_at' => now()->subDay()])->create(['workspace_id' => $this->member->workspace_id, 'status' => 'published']);
    Post::factory()->forChannel($channel, ['status' => 'published', 'published_at' => $latestAt])->create(['workspace_id' => $this->member->workspace_id, 'status' => 'published']);

    $this->actingAs($this->member->user)->getJson($this->url)
        ->assertOk()
        ->assertJsonPath('data.channels.0.last_post_at', $latestAt->toIso8601String());
});

it('hides channels on a switched-off platform', function () {
    Channel::factory()->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'twitter']);
    $linkedIn = Channel::factory()->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'linkedin']);
    PlatformSetting::query()->create(['platform' => 'twitter', 'enabled' => false]);

    $this->actingAs($this->member->user)->getJson($this->url)
        ->assertOk()->assertJsonCount(1, 'data.channels')->assertJsonPath('data.channels.0.id', $linkedIn->id);
});

it('removes a channel: it leaves both lists and the removal is announced', function () {
    Event::fake([ChannelRemoved::class]);
    $channel = Channel::factory()->connected(official: ['access_token' => 'page-token'])->create(['workspace_id' => $this->member->workspace_id]);
    $kept = Channel::factory()->create(['workspace_id' => $this->member->workspace_id]);

    $this->actingAs($this->member->user)->deleteJson("{$this->url}/{$channel->id}")->assertOk()->assertJsonPath('success', true);

    expect($channel->fresh()->trashed())->toBeTrue()
        ->and(ChannelOfficial::query()->findOrFail($channel->id)->access_token)->toBeNull()
        ->and(SocialConnection::query()->count())->toBe(2);
    $this->actingAs($this->member->user)->getJson($this->url)->assertOk()->assertJsonCount(1, 'data.channels')->assertJsonPath('data.channels.0.id', $kept->id);
    Event::assertDispatchedTimes(ChannelRemoved::class, 1);
    Event::assertDispatched(ChannelRemoved::class, fn (ChannelRemoved $event): bool => $event->channel->id === $channel->id);
});

it('treats removing a removed channel as not found', function () {
    $channel = Channel::factory()->create(['workspace_id' => $this->member->workspace_id]);
    $channel->delete();

    $this->actingAs($this->member->user)->deleteJson("{$this->url}/{$channel->id}")->assertNotFound();
});

it('judges logins that refresh themselves by their refresh token, not their short-lived access token', function () {
    $this->freezeTime(function () {
        $channel = fn (string $platform, array $connection, array $official = []) => Channel::factory()
            ->connected($connection, $official)
            ->create(['workspace_id' => $this->member->workspace_id, 'platform' => $platform]);

        $rows = [
            'x refreshing' => [$channel('twitter', ['access_token_expires_at' => now()->addHour(), 'refresh_token' => 'r', 'refresh_token_expires_at' => null]), 'healthy', null],
            'tiktok refreshing' => [$channel('tiktok', ['access_token_expires_at' => now()->addHour(), 'refresh_token' => 'r', 'refresh_token_expires_at' => now()->addDays(300)]), 'healthy', now()->addDays(300)->toIso8601String()],
            'tiktok refresh ending' => [$channel('tiktok', ['access_token_expires_at' => now()->addHour(), 'refresh_token' => 'r', 'refresh_token_expires_at' => now()->addDays(3)]), 'needs_attention', now()->addDays(3)->toIso8601String()],
            'youtube access expired' => [$channel('youtube', ['access_token_expires_at' => now()->subMinute(), 'refresh_token' => 'r', 'refresh_token_expires_at' => null]), 'healthy', null],
            'x both expired' => [$channel('twitter', ['access_token_expires_at' => now()->subHour(), 'refresh_token' => 'r', 'refresh_token_expires_at' => now()->subMinute()]), 'disconnected', now()->subHour()->toIso8601String()],
            'threads no refresh token' => [$channel('threads', ['access_token_expires_at' => now()->addDays(2), 'refresh_token' => null]), 'needs_attention', now()->addDays(2)->toIso8601String()],
            'login needs reconnect' => [$channel('twitter', ['access_token_expires_at' => now()->addHour(), 'refresh_token' => 'r', 'status' => 'needs_reconnect']), 'needs_attention', null],
            'facebook page token' => [$channel('facebook', ['access_token_expires_at' => now()->addDays(2)], ['access_token' => 'page-token', 'token_expires_at' => null]), 'healthy', null],
        ];

        $channels = collect($this->actingAs($this->member->user)->getJson($this->url)->assertOk()->json('data.channels'))->keyBy('id');

        foreach ($rows as $label => [$model, $health, $expiresAt]) {
            expect($channels[$model->id]['health_status'])->toBe($health, $label)
                ->and($channels[$model->id]['token_expires_at'])->toBe($expiresAt, $label);
        }
    });
});

/** A post with a target on each channel; scheduled posts are due tomorrow. */
function readPostTo(array $channels, string $status, string $targetStatus = 'pending'): Post
{
    $factory = Post::factory();
    foreach ($channels as $channel) {
        $factory = $factory->forChannel($channel, ['status' => $targetStatus, 'published_at' => $targetStatus === 'published' ? now()->subDay() : null]);
    }

    return $factory->create(['workspace_id' => $channels[0]->workspace_id, 'status' => $status, 'scheduled_for' => $status === 'scheduled' ? now()->addDay() : null]);
}

it('counts each channel\'s scheduled posts, not drafts or published posts', function () {
    $busy = Channel::factory()->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'twitter']);
    $quiet = Channel::factory()->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'linkedin']);
    readPostTo([$busy, $quiet], 'scheduled');
    readPostTo([$busy], 'scheduled');
    readPostTo([$busy], 'scheduled', 'failed');
    readPostTo([$busy, $quiet], 'draft');
    readPostTo([$busy], 'published', 'published');

    $channels = collect($this->actingAs($this->member->user)->getJson($this->url)->assertOk()->json('data.channels'))->keyBy('id');

    expect($channels[$busy->id]['scheduled_posts'])->toBe(2)
        ->and($channels[$quiet->id]['scheduled_posts'])->toBe(1);
});

it('lists each login\'s channels with their scheduled posts and no tokens', function () {
    $login = SocialConnection::factory()->create(['workspace_id' => $this->member->workspace_id, 'provider' => 'facebook_login', 'access_token' => 'user-secret']);
    $page = Channel::factory()->viaConnection($login, ['access_token' => 'page-secret'])->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'facebook', 'name' => 'Corner Bakery', 'handle' => 'bakery']);
    $instagram = Channel::factory()->viaConnection($login)->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'instagram']);
    Channel::factory()->viaConnection($login)->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'facebook'])->delete();
    readPostTo([$page, $instagram], 'scheduled');
    readPostTo([$page], 'scheduled');

    $response = $this->actingAs($this->member->user)->getJson("/api/v1/workspaces/{$this->member->workspace_id}/connections")->assertOk();

    $channels = collect($response->json('data.connections.0.channels'))->keyBy('id');
    expect($channels->keys()->sort()->values()->all())->toBe(collect([$page->id, $instagram->id])->sort()->values()->all())
        ->and($channels[$page->id])->toBe(['id' => $page->id, 'platform' => 'facebook', 'kind' => 'page', 'name' => 'Corner Bakery', 'handle' => 'bakery', 'scheduled_posts' => 2])
        ->and($channels[$instagram->id]['scheduled_posts'])->toBe(1)
        ->and($response->getContent())->not->toContain('user-secret', 'page-secret', 'access_token', 'refresh_token');
});

it('reads both lists with a query count that does not grow with the number of channels', function () {
    $queries = function (int $channelCount): array {
        $member = WorkspaceMember::factory()->create(['role' => 'member']);
        $login = SocialConnection::factory()->create(['workspace_id' => $member->workspace_id, 'provider' => 'facebook_login']);
        $channels = Channel::factory()->count($channelCount)->viaConnection($login)->create(['workspace_id' => $member->workspace_id, 'platform' => 'facebook']);
        readPostTo($channels->all(), 'scheduled');
        $counts = [];

        foreach (['channels', 'connections'] as $list) {
            // The first request also loads caches (permissions), so only the second one is counted.
            $this->actingAs($member->user)->getJson("/api/v1/workspaces/{$member->workspace_id}/{$list}")->assertOk();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($member->user)->getJson("/api/v1/workspaces/{$member->workspace_id}/{$list}")->assertOk();
            $counts[$list] = count(DB::getQueryLog());
            DB::disableQueryLog();
        }

        return $counts;
    };

    expect($queries(5))->toBe($queries(1));
});

it('counts the scheduled posts going to unhealthy channels', function () {
    $login = SocialConnection::factory()->create(['workspace_id' => $this->member->workspace_id, 'provider' => 'x', 'status' => 'needs_reconnect']);
    $needsReconnect = Channel::factory()->viaConnection($login)->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'twitter']);
    $lost = Channel::factory()->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'linkedin', 'status' => 'lost_access']);
    $healthy = Channel::factory()->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'pinterest']);
    readPostTo([$needsReconnect, $lost], 'scheduled');
    readPostTo([$lost], 'scheduled');
    readPostTo([$healthy], 'scheduled');
    readPostTo([$needsReconnect], 'draft');
    $foreign = Channel::factory()->create(['platform' => 'twitter', 'status' => 'lost_access']);
    readPostTo([$foreign], 'scheduled');

    $this->actingAs($this->member->user)->getJson($this->url)
        ->assertOk()
        ->assertJsonPath('data.unhealthy_scheduled_posts', ['needs_reconnect' => 1, 'lost_access' => 2]);
});

it('counts a lost-access channel whose login also needs reconnecting as lost access only, and ignores removed channels', function () {
    $login = SocialConnection::factory()->create(['workspace_id' => $this->member->workspace_id, 'provider' => 'x', 'status' => 'needs_reconnect']);
    $both = Channel::factory()->viaConnection($login)->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'twitter', 'status' => 'lost_access']);
    $ownStatus = Channel::factory()->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'linkedin', 'status' => 'needs_reconnect']);
    $removed = Channel::factory()->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'linkedin', 'status' => 'lost_access']);
    readPostTo([$both], 'scheduled');
    readPostTo([$ownStatus], 'scheduled');
    readPostTo([$removed], 'scheduled');
    $removed->delete();

    $this->actingAs($this->member->user)->getJson($this->url)
        ->assertOk()
        ->assertJsonPath('data.unhealthy_scheduled_posts', ['needs_reconnect' => 1, 'lost_access' => 1]);
});
