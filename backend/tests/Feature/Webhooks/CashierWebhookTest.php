<?php

use App\Modules\Billing\Queries\SubscriptionAccess;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Notifications\SubscriptionPaymentActionRequiredNotification;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeStripe;

uses(LazilyRefreshDatabase::class);

const WEBHOOK_SECRET = 'whsec_test_secret';

beforeEach(function () {
    config(['cashier.webhook.secret' => WEBHOOK_SECRET]);
    $this->stripe = FakeStripe::install();
    $this->user = User::factory()->create([
        'stripe_id' => 'cus_1',
        'trial_ends_at' => now()->addDays(10),
        'subscription_checkout_id' => 'cs_1',
        'subscription_checkout_expires_at' => now()->addDay(),
    ]);
});

afterEach(fn () => FakeStripe::uninstall());

/** @param array<string, mixed> $object */
function stripeEvent(string $type, array $object, ?int $created = null, ?string $id = null): array
{
    return [
        'id' => $id ?? 'evt_'.Str::random(12),
        'object' => 'event',
        'type' => $type,
        'created' => $created ?? now()->timestamp,
        'data' => ['object' => $object],
    ];
}

/** @param array<string, mixed> $overrides */
function subscriptionObject(string $status, array $overrides = []): array
{
    return array_merge([
        'id' => 'sub_1',
        'object' => 'subscription',
        'customer' => 'cus_1',
        'status' => $status,
        'metadata' => ['type' => 'default', 'name' => 'default'],
        'items' => ['data' => [[
            'id' => 'si_1',
            'price' => ['id' => 'price_49', 'product' => 'prod_1'],
            'quantity' => 1,
        ]]],
        'trial_end' => null,
        'cancel_at_period_end' => false,
        'cancel_at' => null,
        'canceled_at' => null,
    ], $overrides);
}

/** @param array<string, mixed> $event */
function deliver(array $event, ?string $secret = WEBHOOK_SECRET, bool $signed = true): TestResponse
{
    $payload = json_encode($event, JSON_THROW_ON_ERROR);
    $timestamp = now()->timestamp;
    $headers = ['CONTENT_TYPE' => 'application/json'];

    if ($signed) {
        $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", (string) $secret);
        $headers['HTTP_STRIPE_SIGNATURE'] = "t={$timestamp},v1={$signature}";
    }

    return test()->call('POST', '/stripe/webhook', server: $headers, content: $payload);
}

function hasAccess(User $user): bool
{
    return app(SubscriptionAccess::class)->hasAccess($user->fresh());
}

it('rejects webhooks with a missing or invalid signature', function () {
    $event = stripeEvent('customer.subscription.created', subscriptionObject('active'));

    deliver($event, signed: false)->assertForbidden();
    deliver($event, secret: 'whsec_wrong')->assertForbidden();

    expect($this->user->subscriptions()->count())->toBe(0);
});

it('refuses every webhook while no signing secret is configured', function () {
    config(['cashier.webhook.secret' => null]);

    deliver(stripeEvent('customer.subscription.created', subscriptionObject('active')), signed: false)
        ->assertServerError();

    expect($this->user->subscriptions()->count())->toBe(0);
});

it('records a new subscription, unlocks access, and clears the pending checkout', function () {
    $this->user->forceFill(['trial_ends_at' => now()->subDay()])->save();
    expect(hasAccess($this->user))->toBeFalse();

    deliver(stripeEvent('customer.subscription.created', subscriptionObject('active')))->assertOk();

    $user = $this->user->fresh();
    expect(hasAccess($user))->toBeTrue()
        ->and($user->subscription('default')->stripe_status)->toBe('active')
        ->and($user->subscription_checkout_id)->toBeNull()
        ->and($user->subscription_checkout_expires_at)->toBeNull();
});

it('keeps one subscription when the same event is delivered twice', function () {
    $event = stripeEvent('customer.subscription.created', subscriptionObject('active'));

    deliver($event)->assertOk();
    deliver($event)->assertOk();

    expect($this->user->subscriptions()->count())->toBe(1)
        ->and($this->user->subscriptions()->first()->items()->count())->toBe(1);
});

it('ignores a subscription event older than the state it would overwrite', function () {
    $base = now()->timestamp;

    deliver(stripeEvent('customer.subscription.updated', subscriptionObject('active'), $base + 20))->assertOk();
    deliver(stripeEvent('customer.subscription.created', subscriptionObject('incomplete'), $base + 10))->assertOk();
    expect($this->user->fresh()->subscription('default')->stripe_status)->toBe('active');

    deliver(stripeEvent('customer.subscription.deleted', subscriptionObject('canceled'), $base + 40))->assertOk();
    deliver(stripeEvent('customer.subscription.updated', subscriptionObject('active'), $base + 30))->assertOk();

    $this->user->forceFill(['trial_ends_at' => null])->save();
    expect($this->user->subscriptions()->count())->toBe(1)
        ->and($this->user->fresh()->subscription('default')->ended())->toBeTrue()
        ->and(hasAccess($this->user))->toBeFalse();
});

it('follows Stripe status changes for past-due and recovered subscriptions', function () {
    $this->user->forceFill(['trial_ends_at' => null])->save();
    $base = now()->timestamp;

    deliver(stripeEvent('customer.subscription.created', subscriptionObject('active'), $base))->assertOk();
    deliver(stripeEvent('customer.subscription.updated', subscriptionObject('past_due'), $base + 1))->assertOk();
    expect(hasAccess($this->user))->toBeFalse();

    deliver(stripeEvent('customer.subscription.updated', subscriptionObject('active'), $base + 2))->assertOk();
    expect(hasAccess($this->user))->toBeTrue();
});

it('syncs the default card when the customer or its card changes', function (string $type, array $object) {
    $this->stripe->on('GET', '/v1/customers/cus_1', [
        'id' => 'cus_1',
        'object' => 'customer',
        'invoice_settings' => ['default_payment_method' => [
            'id' => 'pm_1', 'object' => 'payment_method', 'type' => 'card', 'customer' => 'cus_1',
            'card' => ['brand' => 'visa', 'last4' => '4242'],
        ]],
    ]);

    deliver(stripeEvent($type, $object))->assertOk();

    expect($this->user->fresh()->pm_type)->toBe('visa')
        ->and($this->user->fresh()->pm_last_four)->toBe('4242');
})->with([
    'customer updated' => ['customer.updated', ['id' => 'cus_1', 'object' => 'customer']],
    'card auto-updated' => ['payment_method.automatically_updated', ['id' => 'pm_1', 'object' => 'payment_method', 'customer' => 'cus_1']],
]);

it('cancels local subscriptions and forgets the customer when Stripe deletes it', function () {
    deliver(stripeEvent('customer.subscription.created', subscriptionObject('active')))->assertOk();

    deliver(stripeEvent('customer.deleted', ['id' => 'cus_1', 'object' => 'customer']))->assertOk();

    $user = $this->user->fresh();
    expect($user->stripe_id)->toBeNull()
        ->and($user->subscription('default')->ended())->toBeTrue()
        ->and(hasAccess($user))->toBeFalse();
});

it('acknowledges invoice payment success without changing state', function () {
    deliver(stripeEvent('invoice.payment_succeeded', [
        'id' => 'in_1', 'object' => 'invoice', 'customer' => 'cus_1', 'metadata' => [],
    ]))->assertOk();

    expect($this->stripe->requests)->toBe([]);
});

it('emails the customer once when an invoice payment needs their action', function () {
    Notification::fake();
    $event = stripeEvent('invoice.payment_action_required', [
        'id' => 'in_1',
        'object' => 'invoice',
        'customer' => 'cus_1',
        'hosted_invoice_url' => 'https://invoice.stripe.com/i/acct_1/in_1',
        'metadata' => [],
    ]);

    deliver($event)->assertOk();
    deliver($event)->assertOk();

    Notification::assertSentToTimes($this->user, SubscriptionPaymentActionRequiredNotification::class, 1);
    Notification::assertSentTo(
        $this->user,
        SubscriptionPaymentActionRequiredNotification::class,
        fn (SubscriptionPaymentActionRequiredNotification $notification): bool => $notification->invoiceUrl === 'https://invoice.stripe.com/i/acct_1/in_1',
    );
});

it('acknowledges unknown events without side effects', function () {
    deliver(stripeEvent('charge.refunded', ['id' => 'ch_1', 'object' => 'charge']))->assertOk();

    expect($this->user->subscriptions()->count())->toBe(0);
});
