<?php

use App\Modules\SocialAccounts\Actions\SyncConnectionChannels;
use App\Modules\SocialAccounts\Data\Destination;
use App\Modules\SocialAccounts\Enums\ChannelKind;
use App\Modules\SocialAccounts\Enums\ChannelStatus;
use App\Modules\SocialAccounts\Enums\ConnectionStatus;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Events\ChannelAdded;
use App\Modules\SocialAccounts\Events\ChannelRemoved;
use App\Modules\SocialAccounts\Events\ConnectionNeedsReconnect;
use App\Modules\SocialAccounts\Exceptions\AuthenticationExpired;
use App\Modules\SocialAccounts\Exceptions\RateLimited;
use App\Modules\SocialAccounts\Exceptions\TemporaryPlatformFailure;
use App\Modules\SocialAccounts\Integrations\Facebook\FacebookIntegration;
use App\Modules\SocialAccounts\Integrations\Facebook\FacebookPages;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\ChannelOfficial;
use App\Modules\SocialAccounts\Models\PlatformSetting;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\Webhooks\Contracts\ResolvesHostnames;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeOAuthProvider;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->member = WorkspaceMember::factory()->create(['role' => 'member']);
    $this->login = SocialConnection::factory()->create(['workspace_id' => $this->member->workspace_id, 'provider' => 'facebook_login', 'access_token' => 'user-token']);
    $this->fake = new FakeOAuthProvider(platform: SocialPlatform::Facebook);
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(destinationProviders: ['facebook' => $this->fake, 'instagram' => $this->fake]));
});

it('caches the provider photo during sync without changing the destination token', function () {
    Storage::fake('public');
    $this->instance(ResolvesHostnames::class, new class implements ResolvesHostnames
    {
        public function resolve(string $host): array
        {
            return ['157.240.1.1'];
        }
    });
    Http::fake(['https://scontent.fbcdn.net/*' => Http::response(UploadedFile::fake()->image('photo.png')->get())]);
    $channel = syncPage($this->login, 'page-photo');
    $this->fake->destinationList = [new Destination('page-photo', SocialPlatform::Facebook, ChannelKind::Page, 'Page', null, 'https://scontent.fbcdn.net/photo.png', accessToken: 'page-token')];

    app(SyncConnectionChannels::class)->execute($this->login, [SocialPlatform::Facebook]);

    expect($channel->fresh()->avatar_url)->toStartWith(Storage::disk('public')->url('avatars/'.$channel->workspace_id.'/'));
    expect($channel->fresh()->official->access_token)->toBe('page-token');
});

function syncPage(SocialConnection $login, string $externalId, array $attributes = [], array $official = []): Channel
{
    return Channel::factory()->viaConnection($login, ['external_id' => $externalId, ...$official])
        ->create(['workspace_id' => $login->workspace_id, 'platform' => 'facebook', 'last_synced_at' => now()->subWeek(), ...$attributes]);
}

function pageDestination(string $externalId, string $name, ?string $token = null, bool $canPublish = true): Destination
{
    return new Destination($externalId, SocialPlatform::Facebook, ChannelKind::Page, $name, strtolower($name), "https://cdn.test/{$externalId}.jpg", $canPublish, $canPublish ? null : 'No', $token);
}

it('updates listed channels, marks missing ones lost_access, revives returning ones and adds nothing', function () {
    $domainEvents = [ChannelAdded::class, ChannelRemoved::class, ConnectionNeedsReconnect::class];
    Event::fake($domainEvents);
    $this->freezeSecond();
    $a = syncPage($this->login, 'page-a', ['name' => 'Old name'], ['access_token' => 'old-token']);
    $b = syncPage($this->login, 'page-b');
    $c = syncPage($this->login, 'page-c', ['status' => 'lost_access']);
    $this->fake->destinationList = [
        pageDestination('page-a', 'Bakery', 'new-page-token'),
        pageDestination('page-c', 'Cafe'),
        pageDestination('page-d', 'Not added'),
    ];

    app(SyncConnectionChannels::class)->execute($this->login, [SocialPlatform::Facebook]);

    $a = $a->fresh();
    expect($a->status)->toBe(ChannelStatus::Active)
        ->and($a->name)->toBe('Bakery')
        ->and($a->handle)->toBe('bakery')
        ->and($a->avatar_url)->toBe('https://cdn.test/page-a.jpg')
        ->and($a->last_synced_at->equalTo(now()))->toBeTrue()
        ->and(ChannelOfficial::query()->findOrFail($a->id)->access_token)->toBe('new-page-token')
        ->and($b->fresh()->status)->toBe(ChannelStatus::LostAccess)
        ->and($b->fresh()->trashed())->toBeFalse()
        ->and($c->fresh()->status)->toBe(ChannelStatus::Active)
        ->and(ChannelOfficial::query()->findOrFail($c->id)->access_token)->toBeNull()
        ->and(Channel::withTrashed()->count())->toBe(3)
        ->and($this->fake->destinationCalls)->toBe(1);
    foreach ($domainEvents as $event) {
        Event::assertNotDispatched($event);
    }
});

it('keeps a present destination that cannot be published to active', function () {
    $page = syncPage($this->login, 'page-a', ['status' => 'lost_access']);
    $this->fake->destinationList = [pageDestination('page-a', 'Bakery', canPublish: false)];

    app(SyncConnectionChannels::class)->execute($this->login, [SocialPlatform::Facebook]);

    expect($page->fresh()->status)->toBe(ChannelStatus::Active);
});

it('changes nothing when the same listing is synced twice', function () {
    $listed = syncPage($this->login, 'page-a');
    $missing = syncPage($this->login, 'page-b');
    $this->fake->destinationList = [pageDestination('page-a', 'Bakery', 'token')];

    app(SyncConnectionChannels::class)->execute($this->login, [SocialPlatform::Facebook]);
    $first = [$listed->fresh()->only('name', 'status'), $missing->fresh()->only('name', 'status')];
    app(SyncConnectionChannels::class)->execute($this->login, [SocialPlatform::Facebook]);

    expect([$listed->fresh()->only('name', 'status'), $missing->fresh()->only('name', 'status')])->toBe($first);
});

it('never touches removed channels or channels of another login', function () {
    $removed = syncPage($this->login, 'page-removed', ['name' => 'Removed']);
    $removed->delete();
    $otherLogin = SocialConnection::factory()->create(['workspace_id' => $this->member->workspace_id, 'provider' => 'facebook_login']);
    $otherPage = syncPage($otherLogin, 'page-other', ['name' => 'Other']);
    $instagramLogin = SocialConnection::factory()->create(['workspace_id' => $this->member->workspace_id, 'provider' => 'instagram_login']);
    $movedInstagram = Channel::factory()->viaConnection($instagramLogin, ['external_id' => 'ig-1'])
        ->create(['workspace_id' => $this->member->workspace_id, 'platform' => 'instagram', 'name' => 'Moved']);
    $this->fake->destinationList = [
        pageDestination('page-removed', 'Renamed'),
        new Destination('ig-1', SocialPlatform::Instagram, ChannelKind::BusinessAccount, 'Renamed IG', 'ig', null),
    ];

    app(SyncConnectionChannels::class)->execute($this->login, [SocialPlatform::Facebook, SocialPlatform::Instagram]);

    expect($removed->fresh()->trashed())->toBeTrue()
        ->and($removed->fresh()->name)->toBe('Removed')
        ->and($otherPage->fresh()->status)->toBe(ChannelStatus::Active)
        ->and($otherPage->fresh()->name)->toBe('Other')
        ->and($movedInstagram->fresh()->name)->toBe('Moved')
        ->and($movedInstagram->fresh()->status)->toBe(ChannelStatus::Active);
});

it('skips a switched-off platform without asking the provider', function () {
    $page = syncPage($this->login, 'page-a', ['name' => 'Bakery']);
    PlatformSetting::query()->create(['platform' => 'facebook', 'enabled' => false]);
    $this->fake->destinationList = [];

    app(SyncConnectionChannels::class)->execute($this->login, [SocialPlatform::Facebook]);

    expect($this->fake->destinationCalls)->toBe(0)
        ->and($page->fresh()->status)->toBe(ChannelStatus::Active);
});

it('changes nothing when the provider fails', function (Throwable $failure) {
    $page = syncPage($this->login, 'page-a', ['name' => 'Bakery']);
    $lost = syncPage($this->login, 'page-b', ['status' => 'lost_access']);
    $this->login->update(['status' => 'active']);
    $this->fake->destinationFailure = $failure;

    app(SyncConnectionChannels::class)->execute($this->login, [SocialPlatform::Facebook]);

    expect($page->fresh()->status)->toBe(ChannelStatus::Active)
        ->and($page->fresh()->name)->toBe('Bakery')
        ->and($lost->fresh()->status)->toBe(ChannelStatus::LostAccess)
        ->and($this->login->fresh()->status)->toBe(ConnectionStatus::Active);
})->with([
    'authentication expired' => [new AuthenticationExpired],
    'temporary failure' => [new TemporaryPlatformFailure],
    'rate limited' => [new RateLimited],
]);

describe('an incomplete Facebook listing', function () {
    beforeEach(function () {
        app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(destinationProviders: ['facebook' => new FacebookIntegration]));
        $this->listed = syncPage($this->login, 'page-1', ['name' => 'Old name']);
        $this->businessPage = syncPage($this->login, 'page-bm', ['name' => 'Client Page']);
        Http::preventStrayRequests();
    });

    $accounts = ['data' => [['id' => 'page-1', 'name' => 'Page One', 'access_token' => 'page-1-token', 'tasks' => ['CREATE_CONTENT']]]];

    it('marks nothing lost_access when Business Manager cannot be read', function () use ($accounts) {
        Http::fake([
            'graph.facebook.com/v21.0/me/accounts*' => $accounts,
            'graph.facebook.com/v21.0/me/businesses*' => Http::response(['error' => ['code' => 200]], 403),
        ]);

        app(SyncConnectionChannels::class)->execute($this->login, [SocialPlatform::Facebook]);

        expect($this->businessPage->fresh()->status)->toBe(ChannelStatus::Active)
            ->and($this->listed->fresh()->name)->toBe('Page One');
    });

    it('marks nothing lost_access when the listing stops at the request cap', function () use ($accounts) {
        Http::fake([
            'graph.facebook.com/v21.0/me/accounts*' => $accounts,
            'graph.facebook.com/v21.0/me/businesses*' => ['data' => array_map(fn (int $i): array => ['id' => "biz-{$i}"], range(1, 100))],
            'graph.facebook.com/v21.0/biz-*' => fn (Request $request) => Http::response(['data' => [
                ['id' => 'page-'.md5($request->url()), 'name' => 'Some Client Page', 'access_token' => 'token', 'tasks' => ['CREATE_CONTENT']],
            ]]),
        ]);

        app(SyncConnectionChannels::class)->execute($this->login, [SocialPlatform::Facebook]);

        expect(count(Http::recorded()))->toBe(FacebookPages::MAX_REQUESTS)
            ->and($this->businessPage->fresh()->status)->toBe(ChannelStatus::Active)
            ->and($this->listed->fresh()->name)->toBe('Page One');
    });

    it('marks a missing Page lost_access when the listing is complete', function () use ($accounts) {
        Http::fake([
            'graph.facebook.com/v21.0/me/accounts*' => $accounts,
            'graph.facebook.com/v21.0/me/businesses*' => ['data' => []],
        ]);

        app(SyncConnectionChannels::class)->execute($this->login, [SocialPlatform::Facebook]);

        expect($this->businessPage->fresh()->status)->toBe(ChannelStatus::LostAccess)
            ->and($this->listed->fresh()->status)->toBe(ChannelStatus::Active);
    });
});
