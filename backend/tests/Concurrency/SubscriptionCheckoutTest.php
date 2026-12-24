<?php

use App\Modules\Billing\Actions\CreateSubscriptionCheckout;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\Support\FakeStripe;
use Tests\TestCase;

uses(TestCase::class, LazilyRefreshDatabase::class);

beforeEach(function () {
    config(['paytosocial.billing.price_id' => 'price_49']);
    $this->sessionStatus = 'open';
    $this->stripe = FakeStripe::install()
        ->on('GET', '/v1/prices/price_49', [
            'id' => 'price_49', 'object' => 'price', 'active' => true, 'currency' => 'usd',
            'unit_amount' => 4900, 'recurring' => ['interval' => 'month', 'interval_count' => 1],
        ])
        ->on('POST', '/v1/customers', ['id' => 'cus_1', 'object' => 'customer'])
        ->on('GET', '/v1/customers/cus_1', ['id' => 'cus_1', 'object' => 'customer'])
        ->on('POST', '/v1/checkout/sessions', fn (): array => [
            'id' => 'cs_'.count($this->stripe->sent('POST', '/v1/checkout/sessions')),
            'object' => 'checkout.session',
            'status' => 'open',
            'url' => 'https://checkout.stripe.com/c/pay/cs_'.count($this->stripe->sent('POST', '/v1/checkout/sessions')),
            'expires_at' => now()->addDay()->timestamp,
        ])
        ->on('GET', '/v1/checkout/sessions/cs_1', fn (): array => [
            'id' => 'cs_1', 'object' => 'checkout.session', 'status' => $this->sessionStatus,
            'url' => 'https://checkout.stripe.com/c/pay/cs_1',
        ]);
});

afterEach(fn () => FakeStripe::uninstall());

// Each call locks the user row first, so concurrent requests serialize and
// later ones find the session recorded by the first. This replays 50 requests
// in sequence against that lock-protected path.
it('returns the same open Checkout session for repeated requests', function () {
    $user = User::factory()->create();
    $checkout = app(CreateSubscriptionCheckout::class);

    $urls = collect(range(1, 50))->map(fn (): string => $checkout->execute($user, 'https://app.test/ok', 'https://app.test/cancel'));

    expect($urls->unique()->all())->toBe(['https://checkout.stripe.com/c/pay/cs_1'])
        ->and($this->stripe->sent('POST', '/v1/checkout/sessions'))->toHaveCount(1)
        ->and($this->stripe->sent('POST', '/v1/customers'))->toHaveCount(1);
});

it('starts a new Checkout once the previous session is no longer open', function () {
    $user = User::factory()->create();
    $checkout = app(CreateSubscriptionCheckout::class);

    $checkout->execute($user, 'https://app.test/ok', 'https://app.test/cancel');
    $this->sessionStatus = 'expired';

    expect($checkout->execute($user, 'https://app.test/ok', 'https://app.test/cancel'))
        ->toBe('https://checkout.stripe.com/c/pay/cs_2')
        ->and($user->fresh()->subscription_checkout_id)->toBe('cs_2');
});
