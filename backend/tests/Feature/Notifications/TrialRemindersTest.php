<?php

use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Notifications\TrialEndingNotification;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Notification::fake();
});

function remindersSentTo(User $user): array
{
    return Notification::sent($user, TrialEndingNotification::class)
        ->map(fn (TrialEndingNotification $notification): string => $notification->stage->value)
        ->all();
}

it('reminds a trial user seven days before, one day before, and when the trial ends, once each', function () {
    $user = User::factory()->create(['trial_ends_at' => now()->addDays(6)]);

    $this->artisan('billing:send-trial-reminders')->assertSuccessful();
    $this->artisan('billing:send-trial-reminders')->assertSuccessful();
    $this->travel(5)->days();
    $this->artisan('billing:send-trial-reminders')->assertSuccessful();
    $this->artisan('billing:send-trial-reminders')->assertSuccessful();
    $this->travel(2)->days();
    $this->artisan('billing:send-trial-reminders')->assertSuccessful();
    $this->artisan('billing:send-trial-reminders')->assertSuccessful();

    expect(remindersSentTo($user))->toBe(['7_days', '1_day', 'ended']);
});

it('sends only the latest reminder that is due', function () {
    $user = User::factory()->create(['trial_ends_at' => now()->addHours(5)]);

    $this->artisan('billing:send-trial-reminders')->assertSuccessful();

    expect(remindersSentTo($user))->toBe(['1_day']);
});

it('never reminds subscribed users or trials far from ending', function () {
    $subscribed = User::factory()->create(['trial_ends_at' => now()->addDays(3)]);
    $subscribed->subscriptions()->create(['type' => 'default', 'stripe_id' => 'sub_1', 'stripe_status' => 'active', 'stripe_price' => 'price_49', 'quantity' => 1]);
    $early = User::factory()->create(['trial_ends_at' => now()->addDays(20)]);
    $longGone = User::factory()->create(['trial_ends_at' => now()->subDays(30)]);

    $this->artisan('billing:send-trial-reminders')->assertSuccessful();

    Notification::assertNothingSentTo([$subscribed, $early, $longGone]);
});

it('emails and stores trial reminders whatever the email preference', function () {
    $user = User::factory()->create(['trial_ends_at' => now()->subHour()]);
    $user->preference()->create(['email_notifications' => false]);

    $this->artisan('billing:send-trial-reminders')->assertSuccessful();

    Notification::assertSentTo($user, TrialEndingNotification::class, fn (TrialEndingNotification $notification, array $channels): bool => $channels === ['database', 'mail']
        && $notification->toMail($user)->actionUrl === config('paytosocial.frontend_url').'/dashboard/billing');
});

it('checks for due trial reminders every hour on one server', function () {
    $event = collect(app(Schedule::class)->events())->first(fn (Event $event): bool => str_contains((string) $event->command, 'billing:send-trial-reminders'));

    expect($event?->expression)->toBe('0 * * * *')
        ->and($event->onOneServer)->toBeTrue()
        ->and($event->withoutOverlapping)->toBeTrue();
});
