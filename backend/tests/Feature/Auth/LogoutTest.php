<?php

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('invalidates the authenticated session on logout', function () {
    config(['session.driver' => 'database']);
    $userClass = config('auth.providers.users.model');
    $user = $userClass::factory()->create([
        'email' => 'user@example.com',
        'password' => 'correct-password',
    ]);
    $login = $this->postJson('/login', [
        'email' => 'user@example.com',
        'password' => 'correct-password',
    ]);
    $sessionId = $login->baseRequest->session()->getId();
    $this->app['auth']->forgetGuards();

    $this->withCookie((string) config('session.cookie'), $sessionId)
        ->withCredentials()
        ->postJson('/logout')
        ->assertNoContent();

    $this->assertGuest('web');
    $this->assertDatabaseMissing('sessions', ['id' => $sessionId]);
});
