<?php

use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Identity\Models\User;
use App\Modules\Publishing\Actions\PublishTarget;
use App\Modules\Publishing\Data\PublishResult;
use App\Modules\Publishing\Models\Post;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\FakePublisher;
use Tests\TestCase;

uses(TestCase::class, LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $this->account = Channel::factory()->create(['workspace_id' => $this->owner->workspace_id, 'platform' => 'twitter']);
    $this->post = Post::factory()->forChannel($this->account)->create(['workspace_id' => $this->owner->workspace_id]);
    $this->publisher = FakePublisher::publishing('tweet-1');
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(publisherProviders: ['twitter' => $this->publisher]));
});

function withOwnerSubscription(User $owner, string $status, ?string $endsAt = null): void
{
    $owner->forceFill(['trial_ends_at' => null])->save();
    $owner->subscriptions()->create([
        'type' => 'default', 'stripe_id' => 'sub_'.Str::random(8), 'stripe_status' => $status,
        'stripe_price' => 'price_49', 'quantity' => 1, 'ends_at' => $endsAt,
    ]);
}

it('publishes for an active subscription or a cancellation grace period', function (string $status, ?string $endsAt) {
    withOwnerSubscription($this->owner->user, $status, $endsAt);

    $this->actingAs($this->owner->user)
        ->postJson("/api/v1/workspaces/{$this->owner->workspace_id}/posts/{$this->post->id}/publish")
        ->assertAccepted()->assertJsonPath('data.status', 'published');
})->with([
    'active' => ['active', null],
    'grace period' => ['active', fn () => now()->addDays(3)->toDateTimeString()],
]);

it('refuses to publish without access and never calls the provider', function (Closure $removeAccess) {
    $removeAccess($this->owner->user);

    $this->actingAs($this->owner->user)
        ->postJson("/api/v1/workspaces/{$this->owner->workspace_id}/posts/{$this->post->id}/publish")
        ->assertStatus(402)->assertJsonPath('error.code', 'SUBSCRIPTION_REQUIRED');

    expect($this->publisher->calls)->toBe([]);
})->with([
    'expired trial' => [fn (User $owner) => $owner->forceFill(['trial_ends_at' => now()->subMinute()])->save()],
    'past due' => [fn (User $owner) => withOwnerSubscription($owner, 'past_due')],
    'ended subscription' => [fn (User $owner) => withOwnerSubscription($owner, 'canceled', now()->subDay()->toDateTimeString())],
]);

it('fails a queued target before the provider call when access ended after it was queued', function () {
    $this->owner->user->forceFill(['trial_ends_at' => now()->subMinute()])->save();
    $target = $this->post->targets()->firstOrFail();

    app(PublishTarget::class)->execute($target->id, (string) Str::uuid());

    expect($target->fresh()->status->value)->toBe('failed')
        ->and($target->fresh()->error_code)->toBe('SUBSCRIPTION_REQUIRED')
        ->and($this->publisher->calls)->toBe([]);
});

it('keeps the provider result when access changes during the provider call', function () {
    $owner = $this->owner->user;
    app()->instance(SocialPlatformRegistry::class, new SocialPlatformRegistry(publisherProviders: [
        'twitter' => $publisher = new FakePublisher(function () use ($owner) {
            $owner->forceFill(['trial_ends_at' => now()->subMinute()])->save();

            return new PublishResult('tweet-7', 'https://social.test/tweet-7');
        }),
    ]));
    $target = $this->post->targets()->firstOrFail();

    app(PublishTarget::class)->execute($target->id, (string) Str::uuid());
    app(PublishTarget::class)->execute($target->id, (string) Str::uuid());

    expect($target->fresh()->status->value)->toBe('published')
        ->and($target->fresh()->external_post_id)->toBe('tweet-7')
        ->and($publisher->calls)->toHaveCount(1);
});

it('publishes through the API with a posts:write key', function () {
    $rawKey = 'ptsl_live_17171717171717171717';
    WorkspaceApiKey::factory()->create([
        'workspace_id' => $this->owner->workspace_id,
        'key_hash' => hash('sha256', $rawKey),
        'scopes' => ['posts:write'],
    ]);

    $this->withToken($rawKey)->postJson("/api/v1/posts/{$this->post->id}/publish")
        ->assertAccepted()->assertJsonPath('data.status', 'published');
});
