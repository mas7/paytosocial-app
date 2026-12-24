<?php

use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\URL;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    config(['paytosocial.frontend_url' => 'https://app.example.test']);
});

it('sends signed-out browsers to the frontend sign-in page', function () {
    $user = User::factory()->unverified()->create();
    $link = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);

    $this->get($link)->assertRedirect('https://app.example.test/auth/sign-in');
});

it('returns to the frontend dashboard after verifying an email address', function () {
    $user = User::factory()->unverified()->create();
    $link = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);

    $this->actingAs($user)->get($link)->assertRedirect('https://app.example.test/dashboard?verified=1');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});
