<?php

use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Support\FakeStripe;

uses(LazilyRefreshDatabase::class);

const PRICE = [
    'id' => 'price_49',
    'object' => 'price',
    'active' => true,
    'type' => 'recurring',
    'currency' => 'usd',
    'unit_amount' => 4900,
    'recurring' => ['interval' => 'month', 'interval_count' => 1],
];

beforeEach(function () {
    config(['paytosocial.billing.price_id' => 'price_49']);
    $this->stripe = FakeStripe::install()
        ->on('GET', '/v1/prices/price_49', PRICE)
        ->on('POST', '/v1/customers', ['id' => 'cus_1', 'object' => 'customer'])
        ->on('POST', '/v1/checkout/sessions', fn (): array => [
            'id' => 'cs_'.(count($this->stripe->sent('POST', '/v1/checkout/sessions'))),
            'object' => 'checkout.session',
            'status' => 'open',
            'url' => 'https://checkout.stripe.com/c/pay/cs_test',
            'expires_at' => now()->addDay()->timestamp,
        ]);
});

afterEach(fn () => FakeStripe::uninstall());

function subscribedUser(array $attributes = []): User
{
    $user = User::factory()->create(array_merge(['stripe_id' => 'cus_1'], $attributes));
    $user->subscriptions()->create([
        'type' => 'default',
        'stripe_id' => 'sub_1',
        'stripe_status' => 'active',
        'stripe_price' => 'price_49',
        'quantity' => 1,
    ]);

    return $user;
}

it('starts every new account on a 30-day trial without a card', function () {
    Notification::fake();
    $this->freezeSecond();

    $this->postJson('/register', [
        'name' => 'Trial User',
        'email' => 'trial@example.com',
        'password' => 'correct-horse-battery',
        'password_confirmation' => 'correct-horse-battery',
    ])->assertCreated();

    expect(User::query()->where('email', 'trial@example.com')->value('trial_ends_at'))
        ->toEqual(now()->addDays(30));
});

it('reports the trial and the single $49 monthly plan', function () {
    $user = User::factory()->create(['trial_ends_at' => now()->addDays(12)]);

    $this->actingAs($user)->getJson('/api/v1/billing/subscription')
        ->assertOk()
        ->assertExactJsonStructure(['data' => [
            'status', 'trial_ends_at', 'on_trial', 'price_cents', 'currency', 'interval',
            'ends_at', 'on_grace_period', 'can_manage',
        ]])
        ->assertJsonPath('data.status', 'trialing')
        ->assertJsonPath('data.on_trial', true)
        ->assertJsonPath('data.price_cents', 4900)
        ->assertJsonPath('data.currency', 'usd')
        ->assertJsonPath('data.interval', 'month')
        ->assertJsonPath('data.can_manage', false);

    $expired = User::factory()->create(['trial_ends_at' => now()->subDay()]);
    $this->actingAs($expired)->getJson('/api/v1/billing/subscription')
        ->assertOk()->assertJsonPath('data.status', 'trial_expired')->assertJsonPath('data.on_trial', false);
});

it('creates a Checkout with the server price that keeps the remaining trial days', function () {
    $this->freezeSecond();
    $user = User::factory()->create(['trial_ends_at' => now()->addDays(20)]);

    $this->actingAs($user)->postJson('/api/v1/billing/checkout')
        ->assertCreated()
        ->assertJsonPath('data.url', 'https://checkout.stripe.com/c/pay/cs_test');

    $session = $this->stripe->sent('POST', '/v1/checkout/sessions')[0]['params'];
    expect($session['mode'])->toBe('subscription')
        ->and($session['line_items'][0]['price'])->toBe('price_49')
        ->and((int) $session['subscription_data']['trial_end'])->toBe(now()->addDays(20)->timestamp)
        ->and($user->fresh()->subscription_checkout_id)->toBe('cs_1');
});

it('bills immediately when the trial is already over', function () {
    $user = User::factory()->create(['trial_ends_at' => now()->subDay()]);

    $this->actingAs($user)->postJson('/api/v1/billing/checkout')->assertCreated();

    $session = $this->stripe->sent('POST', '/v1/checkout/sessions')[0]['params'];
    expect($session['subscription_data'] ?? [])->not->toHaveKey('trial_end');
});

it('never accepts a client-supplied price, amount, or quantity', function (string $field) {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/billing/checkout', [$field => 'price_cheap'])
        ->assertUnprocessable()->assertJsonValidationErrors([$field], 'error.details.errors');

    expect($this->stripe->requests)->toBe([]);
})->with(['price', 'price_id', 'amount', 'quantity', 'workspaces']);

it('refuses to start a second subscription', function () {
    $this->actingAs(subscribedUser())->postJson('/api/v1/billing/checkout')
        ->assertConflict()->assertJsonPath('error.code', 'ALREADY_SUBSCRIBED');

    expect($this->stripe->sent('POST', '/v1/checkout/sessions'))->toBe([]);
});

it('rejects a configured Stripe price that is not $49 per month in USD', function (array $price) {
    $this->stripe->on('GET', '/v1/prices/price_49', array_replace_recursive(PRICE, $price));

    $this->actingAs(User::factory()->create())->postJson('/api/v1/billing/checkout')
        ->assertServerError();

    expect($this->stripe->sent('POST', '/v1/checkout/sessions'))->toBe([]);
})->with([
    'wrong amount' => [['unit_amount' => 4500]],
    'wrong currency' => [['currency' => 'eur']],
    'yearly' => [['recurring' => ['interval' => 'year']]],
    'inactive' => [['active' => false]],
]);

it('opens the Stripe billing portal only for users with a billing account', function () {
    $this->stripe->on('POST', '/v1/billing_portal/sessions', ['object' => 'billing_portal.session', 'url' => 'https://billing.stripe.com/p/session_1']);

    $this->actingAs(User::factory()->create())->postJson('/api/v1/billing/portal')
        ->assertConflict()->assertJsonPath('error.code', 'BILLING_ACCOUNT_MISSING');

    $this->actingAs(subscribedUser())->postJson('/api/v1/billing/portal')
        ->assertOk()->assertJsonPath('data.url', 'https://billing.stripe.com/p/session_1');
});

it('cancels the subscription and deletes the owned workspace when an owner deletes their account', function () {
    $this->stripe->on('DELETE', '/v1/subscriptions/sub_1', ['id' => 'sub_1', 'object' => 'subscription', 'status' => 'canceled']);
    config(['sanctum.stateful' => ['frontend.test']]);
    $user = subscribedUser(['password' => 'correct-password']);
    $membership = WorkspaceMember::factory()->create(['user_id' => $user->id, 'role' => 'owner']);
    $this->actingAs($user, 'web');

    $this->withHeader('Origin', 'https://frontend.test')
        ->deleteJson('/api/v1/me', ['password' => 'correct-password'])
        ->assertNoContent();

    expect($this->stripe->sent('DELETE', '/v1/subscriptions/sub_1'))->toHaveCount(1);
    $this->assertDatabaseMissing('workspaces', ['id' => $membership->workspace_id]);
});

it('cancels an existing subscription immediately before deleting the account', function () {
    $this->stripe->on('DELETE', '/v1/subscriptions/sub_1', ['id' => 'sub_1', 'object' => 'subscription', 'status' => 'canceled']);
    config(['sanctum.stateful' => ['frontend.test']]);
    $user = subscribedUser(['password' => 'correct-password']);
    $this->actingAs($user, 'web');

    $this->withHeader('Origin', 'https://frontend.test')
        ->deleteJson('/api/v1/me', ['password' => 'correct-password'])
        ->assertNoContent();

    expect($this->stripe->sent('DELETE', '/v1/subscriptions/sub_1'))->toHaveCount(1)
        ->and(User::query()->find($user->id))->toBeNull();
});
