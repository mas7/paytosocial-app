<?php

use App\Modules\Notifications\Notifications\ContactMessageNotification;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    Notification::fake();
    config(['paytosocial.support_email' => 'support@paytosocial.test']);
});

/** @param array<string, mixed> $overrides */
function contactMessage(array $overrides = []): array
{
    return [
        'name' => 'Dana Writer',
        'email' => 'dana@example.com',
        'topic' => 'billing',
        'message' => 'How does the trial work for agencies?',
        ...$overrides,
    ];
}

it('sends a contact message to support with the sender as the reply-to address', function () {
    $this->postJson('/api/v1/contact', contactMessage())->assertAccepted()->assertJsonPath('success', true);

    Notification::assertSentOnDemand(ContactMessageNotification::class, function (ContactMessageNotification $notification, array $channels, AnonymousNotifiable $notifiable): bool {
        $mail = $notification->toMail($notifiable);

        return $notifiable->routeNotificationFor('mail') === 'support@paytosocial.test'
            && $channels === ['mail']
            && $mail->replyTo === [['dana@example.com', 'Dana Writer']]
            && $mail->subject === '[billing] Dana Writer via paytosocial.com'
            && in_array('How does the trial work for agencies?', $mail->introLines, true);
    });
});

it('rejects invalid contact messages', function (array $overrides, string $field) {
    $this->postJson('/api/v1/contact', contactMessage($overrides))
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field], 'error.details.errors');

    Notification::assertNothingSent();
})->with([
    'missing name' => [['name' => ''], 'name'],
    'name with a line break' => [['name' => "Dana\r\nBcc: victim@example.com"], 'name'],
    'bad email' => [['email' => 'not-an-email'], 'email'],
    'unknown topic' => [['topic' => 'press'], 'topic'],
    'message too short' => [['message' => 'Hi'], 'message'],
    'message too long' => [['message' => str_repeat('a', 5001)], 'message'],
]);

it('limits contact messages to five per ten minutes from one address', function () {
    foreach (range(1, 5) as $ignored) {
        $this->postJson('/api/v1/contact', contactMessage())->assertAccepted();
    }

    $this->postJson('/api/v1/contact', contactMessage())->assertTooManyRequests();
    $this->travel(11)->minutes();
    $this->postJson('/api/v1/contact', contactMessage())->assertAccepted();
});

it('does not offer an open newsletter endpoint', function () {
    $this->postJson('/api/v1/subscribe', ['email' => 'anyone@example.com'])->assertNotFound();
});
