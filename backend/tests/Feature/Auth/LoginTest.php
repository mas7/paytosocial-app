<?php

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(LazilyRefreshDatabase::class);

it('returns indistinguishable errors for unknown email and wrong password', function () {
    $userClass = config('auth.providers.users.model');
    $userClass::factory()->create([
        'email' => 'known@example.com',
        'password' => 'correct-password',
    ]);

    $unknown = $this->postJson('/login', [
        'email' => 'unknown@example.com',
        'password' => 'wrong-password',
    ]);
    $wrong = $this->postJson('/login', [
        'email' => 'known@example.com',
        'password' => 'wrong-password',
    ]);

    $unknown->assertUnprocessable();
    $wrong->assertUnprocessable();
    expect($unknown->json())->toBe($wrong->json());
});

it('creates an authenticated session with secure shared-domain cookie settings', function () {
    config([
        'session.driver' => 'database',
        'session.cookie' => 'paytosocial_session',
        'session.domain' => '.paytosocial.com',
        'session.secure' => true,
        'session.http_only' => true,
        'session.same_site' => 'lax',
    ]);
    $userClass = config('auth.providers.users.model');
    $user = $userClass::factory()->create([
        'email' => 'user@example.com',
        'password' => 'correct-password',
    ]);

    $response = $this->postJson('/login', [
        'email' => 'USER@EXAMPLE.COM',
        'password' => 'correct-password',
    ]);

    $response->assertOk()->assertCookie('paytosocial_session');
    $this->assertAuthenticatedAs($user, 'web');
    $this->assertDatabaseHas('sessions', ['user_id' => $user->getKey()]);
    $payload = DB::table('sessions')
        ->where('id', $response->baseRequest->session()->getId())
        ->value('payload');
    $session = json_decode((string) base64_decode((string) $payload), true);
    $cookie = collect($response->headers->getCookies())
        ->first(fn ($cookie): bool => $cookie->getName() === 'paytosocial_session');
    expect($session['password_hash_web'] ?? null)->toBeString()
        ->and($cookie)->not->toBeNull()
        ->and($cookie->isSecure())->toBeTrue()
        ->and($cookie->isHttpOnly())->toBeTrue()
        ->and($cookie->getDomain())->toBe('.paytosocial.com')
        ->and($cookie->getSameSite())->toBe('lax');
});

it('signs in as the submitted user when the browser is still signed in as someone else', function () {
    $userClass = config('auth.providers.users.model');
    $remembered = $userClass::factory()->create();
    $user = $userClass::factory()->create(['email' => 'user@example.com', 'password' => 'correct-password']);

    $this->actingAs($remembered, 'web')
        ->withSession(['leftover' => 'old session'])
        ->postJson('/login', ['email' => 'user@example.com', 'password' => 'correct-password'])
        ->assertOk();

    $this->assertAuthenticatedAs($user, 'web');
    expect(session()->has('leftover'))->toBeFalse();
});

it('signs the old user out when a signed-in browser submits wrong credentials', function () {
    $userClass = config('auth.providers.users.model');
    $remembered = $userClass::factory()->create();

    $this->actingAs($remembered, 'web')
        ->postJson('/login', ['email' => 'nobody@example.com', 'password' => 'wrong-password'])
        ->assertUnprocessable();

    $this->assertGuest('web');
});

it('still redirects a signed-in browser that is not asking for JSON', function () {
    $userClass = config('auth.providers.users.model');

    $this->actingAs($userClass::factory()->create(), 'web')
        ->post('/login', ['email' => 'user@example.com', 'password' => 'correct-password'])
        ->assertRedirect();
});
