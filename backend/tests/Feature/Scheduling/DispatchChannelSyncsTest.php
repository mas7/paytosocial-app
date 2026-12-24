<?php

use App\Modules\Identity\Models\User;
use App\Modules\SocialAccounts\Data\Destination;
use App\Modules\SocialAccounts\Enums\ChannelKind;
use App\Modules\SocialAccounts\Enums\ChannelStatus;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Jobs\SyncConnectionChannelsJob;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakeOAuthProvider;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->owner = WorkspaceMember::factory()->create(['role' => 'owner']);
});

function syncedLogin(string $workspaceId, array $attributes = [], int $channels = 1): SocialConnection
{
    $login = SocialConnection::factory()->create(['workspace_id' => $workspaceId, 'provider' => 'x', ...$attributes]);
    Channel::factory()->count($channels)->viaConnection($login)->create(['workspace_id' => $workspaceId, 'platform' => 'twitter']);

    return $login;
}

it('queues one sync per active login with channels in a workspace that can reach platforms', function () {
    Queue::fake();
    $due = syncedLogin($this->owner->workspace_id, channels: 2);
    syncedLogin($this->owner->workspace_id, ['status' => 'needs_reconnect']);
    SocialConnection::factory()->create(['workspace_id' => $this->owner->workspace_id, 'provider' => 'x']);
    $onlyRemoved = syncedLogin($this->owner->workspace_id);
    Channel::query()->whereHas('official', fn ($official) => $official->where('connection_id', $onlyRemoved->id))->get()->each->delete();
    $lapsed = WorkspaceMember::factory()->create(['role' => 'owner']);
    User::query()->whereKey($lapsed->user_id)->update(['trial_ends_at' => now()->subMinute()]);
    syncedLogin($lapsed->workspace_id);
    $removedLogin = syncedLogin($this->owner->workspace_id);
    $removedLogin->delete();

    $this->artisan('social-accounts:dispatch-channel-syncs')->assertSuccessful();

    Queue::assertPushedTimes(SyncConnectionChannelsJob::class, 1);
    Queue::assertPushed(SyncConnectionChannelsJob::class, fn (SyncConnectionChannelsJob $job): bool => $job->connectionId === $due->id
        && $job->queue === 'tokens'
        && $job instanceof ShouldBeUnique
        && $job->uniqueId() === $due->id
        && ! str_contains(serialize($job), (string) $due->access_token));
});

it('syncs every platform the login has channels on when the job runs', function () {
    $login = SocialConnection::factory()->create(['workspace_id' => $this->owner->workspace_id, 'provider' => 'facebook_login']);
    $page = Channel::factory()->viaConnection($login, ['external_id' => 'page-1'])->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'facebook']);
    $gone = Channel::factory()->viaConnection($login, ['external_id' => 'page-2'])->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'facebook']);
    $instagram = Channel::factory()->viaConnection($login, ['external_id' => 'ig-1'])->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'instagram', 'status' => 'lost_access']);
    $fake = new FakeOAuthProvider(platform: SocialPlatform::Facebook);
    $fake->destinationList = [
        new Destination('page-1', SocialPlatform::Facebook, ChannelKind::Page, 'Renamed', null, null),
        new Destination('ig-1', SocialPlatform::Instagram, ChannelKind::BusinessAccount, 'Back', null, null),
    ];
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(destinationProviders: ['facebook' => $fake, 'instagram' => $fake]));

    SyncConnectionChannelsJob::dispatchSync($login->id);

    expect($page->fresh()->name)->toBe('Renamed')
        ->and($gone->fresh()->status)->toBe(ChannelStatus::LostAccess)
        ->and($instagram->fresh()->status)->toBe(ChannelStatus::Active)
        ->and($fake->destinationCalls)->toBe(2);
});

it('does nothing for a login removed after the job was queued', function () {
    $login = syncedLogin($this->owner->workspace_id);
    $fake = FakeOAuthProvider::forTwitter();
    $login->delete();

    SyncConnectionChannelsJob::dispatchSync($login->id);

    expect($fake->destinationCalls)->toBe(0);
});

it('runs the channel sync dispatch daily on one server without overlapping', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, 'social-accounts:dispatch-channel-syncs'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 0 * * *')
        ->and($event->onOneServer)->toBeTrue()
        ->and($event->withoutOverlapping)->toBeTrue();
});
