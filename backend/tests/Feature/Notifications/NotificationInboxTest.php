<?php

use App\Modules\Billing\Enums\TrialReminder;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Notifications\TrialEndingNotification;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create(['trial_ends_at' => now()->addDays(6)]);
    $this->user->notifyNow(new TrialEndingNotification(TrialReminder::SevenDays), ['database']);
    $this->travel(1)->minute();
    $this->user->notifyNow(new TrialEndingNotification(TrialReminder::OneDay), ['database']);
});

it('lists my notifications newest first with an unread count', function () {
    $this->actingAs($this->user)->getJson('/api/v1/me/notifications')
        ->assertOk()
        ->assertJsonPath('data.unread_count', 2)
        ->assertJsonPath('data.pagination.total', 2)
        ->assertJsonPath('data.notifications.0.type', 'billing.trial_ending')
        ->assertJsonPath('data.notifications.0.data.stage', '1_day')
        ->assertJsonPath('data.notifications.0.read_at', null);
});

it('marks one notification or all of them read', function () {
    $first = $this->user->notifications()->latest()->firstOrFail();

    $this->actingAs($this->user)->postJson("/api/v1/me/notifications/{$first->id}/read")
        ->assertOk()->assertJsonPath('data.id', $first->id);
    $this->actingAs($this->user)->getJson('/api/v1/me/notifications?filter[unread]=1')
        ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.unread_count', 1);

    $this->actingAs($this->user)->postJson('/api/v1/me/notifications/read-all')
        ->assertOk()->assertJsonPath('data.updated_count', 1);
    expect($this->user->unreadNotifications()->count())->toBe(0);
});

it('hides other people\'s notifications', function () {
    $other = User::factory()->create();
    $notification = $this->user->notifications()->firstOrFail();

    $this->actingAs($other)->getJson('/api/v1/me/notifications')->assertOk()->assertJsonPath('data.pagination.total', 0);
    $this->actingAs($other)->postJson("/api/v1/me/notifications/{$notification->id}/read")->assertNotFound();
});

it('requires a signed-in user', function () {
    $this->getJson('/api/v1/me/notifications')->assertUnauthorized();
});
