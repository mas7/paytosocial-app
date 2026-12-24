<?php

use App\Modules\Billing\Exceptions\EmailVerificationRequired;
use App\Modules\Billing\Exceptions\SubscriptionRequired;
use App\Modules\Billing\Queries\SubscriptionAccess;
use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, LazilyRefreshDatabase::class);

function subscribeUser(User $user, string $status, ?string $endsAt = null): void
{
    $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_'.Str::random(10),
        'stripe_status' => $status,
        'stripe_price' => 'price_49',
        'quantity' => 1,
        'ends_at' => $endsAt,
    ]);
}

it('grants access during the 30-day generic trial and denies it afterwards', function () {
    $onTrial = User::factory()->create(['trial_ends_at' => now()->addDay()]);
    $expired = User::factory()->create(['trial_ends_at' => now()->subSecond()]);
    $access = app(SubscriptionAccess::class);

    expect($access->hasAccess($onTrial))->toBeTrue()
        ->and($access->hasAccess($expired))->toBeFalse();
});

it('grants access to active subscriptions and cancellation grace periods only', function (string $status, ?string $endsAt, bool $granted) {
    $user = User::factory()->create(['trial_ends_at' => now()->subDay()]);
    subscribeUser($user, $status, $endsAt);

    expect(app(SubscriptionAccess::class)->hasAccess($user->fresh()))->toBe($granted);
})->with([
    'active' => ['active', null, true],
    'trialing subscription' => ['trialing', null, true],
    'grace period' => ['active', now()->addDays(3)->toDateTimeString(), true],
    'ended cancellation' => ['canceled', now()->subMinute()->toDateTimeString(), false],
    'past due' => ['past_due', null, false],
    'unpaid' => ['unpaid', null, false],
    'incomplete' => ['incomplete', null, false],
    'incomplete expired' => ['incomplete_expired', null, false],
]);

it('decides workspace access by the owner, not the member', function () {
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    $owner = $member->workspace->members()->where('role', 'owner')->firstOrFail()->user;
    $access = app(SubscriptionAccess::class);

    $member->user->forceFill(['trial_ends_at' => now()->subDay()])->save();
    expect($access->hasWorkspaceAccess($member->workspace))->toBeTrue();

    $owner->forceFill(['trial_ends_at' => now()->subDay()])->save();
    expect($access->hasWorkspaceAccess($member->workspace->fresh()))->toBeFalse()
        ->and(fn () => $access->ensureWorkspaceAccess($member->workspace->fresh()))
        ->toThrow(SubscriptionRequired::class);
});

it('requires a verified owner email before a trial workspace connects accounts or publishes', function () {
    $owner = WorkspaceMember::factory()->create(['role' => 'owner']);
    $access = app(SubscriptionAccess::class);

    $owner->user->forceFill(['email_verified_at' => null])->save();
    expect(fn () => $access->ensureCanReachPlatforms($owner->workspace->fresh()))
        ->toThrow(EmailVerificationRequired::class);

    subscribeUser($owner->user, 'active');
    $access->ensureCanReachPlatforms($owner->workspace->fresh());
    expect(true)->toBeTrue();
});
