<?php

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(LazilyRefreshDatabase::class);

it('returns 419 when registration has no CSRF token', function () {
    $this->app->detectEnvironment(fn (): string => 'local');

    $this->postJson('/register', [
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertStatus(419);
});

it('registers a UUID user with normalized email and optional image', function () {
    Notification::fake();

    $response = $this->postJson('/register', [
        'name' => 'Ada Lovelace',
        'email' => 'ADA@EXAMPLE.COM',
        'image' => 'https://cdn.example.com/ada.png',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertCreated();
    $this->assertAuthenticated('web');
    $this->assertDatabaseHas('users', [
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.com',
        'image' => 'https://cdn.example.com/ada.png',
    ]);
    expect(auth('web')->id())->toBeString()->toMatch('/^[0-9a-f-]{36}$/');
    Notification::assertSentTo(auth('web')->user(), VerifyEmail::class);
});

it('returns 422 when normalized email is already registered', function () {
    $userClass = config('auth.providers.users.model');
    $userClass::factory()->create(['email' => 'Owner@Example.COM']);

    $this->postJson('/register', [
        'name' => 'Other Owner',
        'email' => 'owner@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertUnprocessable()->assertJsonValidationErrors('email');

    expect($userClass::query()->count())->toBe(1);
});

it('preserves an imported UUID', function () {
    $userClass = config('auth.providers.users.model');
    $id = '018f3a7e-7b44-7c3a-9f10-2d8f7c0cb810';

    $user = $userClass::factory()->create(['id' => $id]);

    expect($user->getKey())->toBe($id);
    $this->assertDatabaseHas('users', ['id' => $id]);
});

it('registers a new user when the browser is still signed in as someone else', function () {
    Notification::fake();
    $remembered = config('auth.providers.users.model')::factory()->create();

    $this->actingAs($remembered, 'web')->postJson('/register', [
        'name' => 'New Person',
        'email' => 'new.person@example.com',
        'password' => 'Str0ng!Passw0rd-2026',
        'password_confirmation' => 'Str0ng!Passw0rd-2026',
    ])->assertCreated();

    expect(auth('web')->user()?->email)->toBe('new.person@example.com');
});
