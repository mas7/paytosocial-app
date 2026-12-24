<?php

use Database\Seeders\InternalRoleSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(LazilyRefreshDatabase::class);

it('returns 401 for an unauthenticated current-user request', function () {
    $this->getJson('/api/v1/me')->assertUnauthorized();
});

it('returns the exact frontend-compatible current-user serialization from a session cookie', function () {
    config([
        'session.driver' => 'database',
        'sanctum.stateful' => ['frontend.test'],
    ]);
    $userClass = config('auth.providers.users.model');
    $user = $userClass::factory()->create([
        'id' => '018f3a7e-7b44-7c3a-9f10-2d8f7c0cb810',
        'name' => null,
        'email' => 'ada@example.com',
        'image' => 'https://cdn.example.com/ada.png',
        'email_verified_at' => now(),
        'password' => 'correct-password',
    ]);
    $login = $this->postJson('/login', [
        'email' => 'ada@example.com',
        'password' => 'correct-password',
    ]);
    $sessionId = $login->baseRequest->session()->getId();
    $this->app['auth']->forgetGuards();

    $this->withCookie((string) config('session.cookie'), $sessionId)
        ->withCredentials()
        ->getJson('/api/v1/me', ['Origin' => 'https://frontend.test'])
        ->assertExactJson([
            'data' => [
                'id' => $user->getKey(),
                'email' => 'ada@example.com',
                'name' => null,
                'image' => 'https://cdn.example.com/ada.png',
                'emailVerified' => true,
                'platform_permissions' => [],
                'impersonator' => null,
            ],
        ]);
});

it('updates profile fields, normalizes email, and requires re-verification', function () {
    Notification::fake();
    $userClass = config('auth.providers.users.model');
    $user = $userClass::factory()->create([
        'email' => 'old@example.com',
        'image' => null,
    ]);
    $this->actingAs($user, 'web');

    $this->putJson('/user/profile-information', [
        'name' => 'New Name',
        'email' => 'NEW@EXAMPLE.COM',
        'image' => 'https://cdn.example.com/new.png',
    ])->assertOk();

    $this->assertDatabaseHas('users', [
        'id' => $user->getKey(),
        'name' => 'New Name',
        'email' => 'new@example.com',
        'image' => 'https://cdn.example.com/new.png',
        'email_verified_at' => null,
    ]);
    Notification::assertSentTo($user, VerifyEmail::class);
});

it('allows credentialed SPA preflights with JSON and X-XSRF headers on verification routes', function (string $path, string $method) {
    config(['cors.allowed_origins' => ['https://frontend.test']]);

    $response = $this->json('OPTIONS', $path, [], [
        'Origin' => 'https://frontend.test',
        'Access-Control-Request-Method' => $method,
        'Access-Control-Request-Headers' => 'content-type,x-xsrf-token',
    ]);

    $response->assertNoContent()
        ->assertHeader('Access-Control-Allow-Origin', 'https://frontend.test')
        ->assertHeader('Access-Control-Allow-Credentials', 'true');
    expect(strtolower((string) $response->headers->get('Access-Control-Allow-Headers')))
        ->toContain('content-type')
        ->toContain('x-xsrf-token');
})->with([
    'verification link' => ['/email/verify/user-id/signature', 'GET'],
    'verification notification' => ['/email/verification-notification', 'POST'],
]);

it('lists the platform permissions of staff so the dashboard can show admin tools', function () {
    $this->seed(InternalRoleSeeder::class);
    $userClass = config('auth.providers.users.model');
    $operator = $userClass::factory()->create();
    $operator->assignRole('operations');

    $this->actingAs($operator)->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.platform_permissions', ['platform.operations.run', 'platform.operations.view']);
});
