<?php

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

uses(LazilyRefreshDatabase::class);

it('resets a forgotten password through the Fortify notification token', function () {
    Notification::fake();
    $userClass = config('auth.providers.users.model');
    $user = $userClass::factory()->create([
        'email' => 'user@example.com',
        'password' => 'old-password',
    ]);
    $apiSessionId = loginThroughFortify($this, $user);
    $fortifySessionId = loginThroughFortify($this, $user);
    expect($apiSessionId)->not->toBe($fortifySessionId);

    $this->postJson('/forgot-password', ['email' => 'USER@EXAMPLE.COM'])->assertOk();
    $token = null;
    Notification::assertSentTo(
        $user,
        ResetPassword::class,
        function (ResetPassword $notification) use (&$token): bool {
            $token = $notification->token;

            return true;
        },
    );
    $this->postJson('/reset-password', [
        'token' => $token,
        'email' => 'USER@EXAMPLE.COM',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertOk();

    expect(Hash::check('new-password', $user->fresh()->password))->toBeTrue();
    $this->assertGuest('web');
    forgetResolvedSessionState();

    $this->withCookie((string) config('session.cookie'), $apiSessionId)
        ->withCredentials()
        ->getJson('/api/v1/me', ['Origin' => 'https://frontend.test'])
        ->assertUnauthorized();
    forgetResolvedSessionState();
    $this->withCookie((string) config('session.cookie'), $fortifySessionId)
        ->withCredentials()
        ->putJson('/user/profile-information', [
            'name' => 'Stale Session',
            'email' => 'stale@example.com',
            'image' => null,
        ], ['Origin' => 'https://frontend.test'])
        ->assertUnauthorized();
});

it('builds the headless reset email with a safely encoded frontend URL', function () {
    config(['paytosocial.frontend_url' => 'https://app.example.test/']);
    $userClass = config('auth.providers.users.model');
    $user = $userClass::factory()->make(['email' => 'ada+reset@example.com']);

    $mail = (new ResetPassword('token /?&='))->toMail($user);

    expect($mail->actionUrl)->toBe(
        'https://app.example.test/auth/reset-password?token=token%20%2F%3F%26%3D&email=ada%2Breset%40example.com',
    );
});

it('keeps the current real login and revokes another real login after password change', function (string $method, string $uri, array $payload) {
    Notification::fake();
    config([
        'session.driver' => 'database',
        'sanctum.stateful' => ['frontend.test'],
    ]);
    $userClass = config('auth.providers.users.model');
    $user = $userClass::factory()->create(['password' => 'old-password']);
    $currentSessionId = loginThroughFortify($this, $user);
    $otherSessionId = loginThroughFortify($this, $user);

    expect($currentSessionId)->not->toBe($otherSessionId)
        ->and(authenticatedSessionPasswordHash($currentSessionId))->toBeString()
        ->and(authenticatedSessionPasswordHash($otherSessionId))->toBeString();

    $this->withCookie((string) config('session.cookie'), $currentSessionId)
        ->withCredentials()
        ->putJson('/user/password', [
            'current_password' => 'old-password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertOk();
    forgetResolvedSessionState();

    expect(Hash::check('new-password', $user->fresh()->password))->toBeTrue();
    expect(authenticatedSessionPasswordHash($currentSessionId))
        ->not->toBe(authenticatedSessionPasswordHash($otherSessionId));

    $this->withCookie((string) config('session.cookie'), $otherSessionId)
        ->withCredentials()
        ->json($method, $uri, $payload, ['Origin' => 'https://frontend.test'])
        ->assertUnauthorized();
    forgetResolvedSessionState();
    $this->withCookie((string) config('session.cookie'), $currentSessionId)
        ->withCredentials()
        ->getJson('/api/v1/me', ['Origin' => 'https://frontend.test'])
        ->assertOk();
})->with([
    'Sanctum API route' => ['GET', '/api/v1/me', []],
    'authenticated Fortify web route' => [
        'PUT',
        '/user/profile-information',
        ['name' => 'Stale Session', 'email' => 'stale@example.com', 'image' => null],
    ],
]);

function loginThroughFortify(object $test, object $user): string
{
    config([
        'session.driver' => 'database',
        'sanctum.stateful' => ['frontend.test'],
    ]);
    $response = $test
        ->withCookie((string) config('session.cookie'), Str::random(40))
        ->withCredentials()
        ->postJson('/login', [
            'email' => $user->email,
            'password' => 'old-password',
        ])->assertOk();
    $sessionId = $response->baseRequest->session()->getId();

    forgetResolvedSessionState();

    return $sessionId;
}

function forgetResolvedSessionState(): void
{
    app('auth')->forgetGuards();
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
}

function authenticatedSessionPasswordHash(string $sessionId): ?string
{
    $payload = DB::table('sessions')->where('id', $sessionId)->value('payload');
    $data = json_decode((string) base64_decode((string) $payload), true);

    return $data['password_hash_web'] ?? null;
}
