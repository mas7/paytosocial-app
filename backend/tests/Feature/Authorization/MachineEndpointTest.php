<?php

use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    config([
        'cache.default' => 'array',
        'paytosocial.machine_secret' => 'task-nine-machine-secret',
    ]);
    Cache::flush();
    $this->travelTo('2026-09-05 12:00:00');
    Route::middleware(['api', 'machine'])->post('/api/v1/testing/machine', fn () => [
        'principal' => request()->attributes->get('principal_type'),
        'has_user' => request()->user() !== null,
    ]);
});

it('accepts a fresh HMAC signature bound to timestamp, method, path, and body', function () {
    $timestamp = (string) now()->timestamp;
    $nonce = str_repeat('a', 64);
    $body = json_encode(['post_id' => 'post-123'], JSON_THROW_ON_ERROR);
    $signature = hash_hmac('sha256', $timestamp."\n".$nonce."\nPOST\n/api/v1/testing/machine\n".$body, 'task-nine-machine-secret');

    $this->withHeaders([
        'X-Machine-Timestamp' => $timestamp,
        'X-Machine-Nonce' => $nonce,
        'X-Machine-Signature' => $signature,
    ])->postJson('/api/v1/testing/machine', ['post_id' => 'post-123'])
        ->assertOk()->assertJson(['principal' => 'machine', 'has_user' => false]);
});

it('returns the same 401 for missing, invalid, stale, or incorrectly bound signatures', function (array $headers, array $payload) {
    $this->withHeaders($headers)->postJson('/api/v1/testing/machine', $payload)
        ->assertUnauthorized()
        ->assertJsonPath('error.type', 'authentication_error')
        ->assertJsonPath('error.code', 'UNAUTHENTICATED')
        ->assertJsonPath('error.message', 'Unauthenticated.');
})->with(function () {
    $fresh = (string) now()->timestamp;
    $stale = (string) now()->subMinutes(6)->timestamp;
    $nonce = str_repeat('b', 64);
    $body = json_encode(['post_id' => 'post-123'], JSON_THROW_ON_ERROR);

    return [
        'missing' => [[], ['post_id' => 'post-123']],
        'invalid' => [[
            'X-Machine-Timestamp' => $fresh,
            'X-Machine-Nonce' => $nonce,
            'X-Machine-Signature' => str_repeat('0', 64),
        ], ['post_id' => 'post-123']],
        'malformed nonce' => [[
            'X-Machine-Timestamp' => $fresh,
            'X-Machine-Nonce' => 'not-a-random-32-byte-hex-nonce',
            'X-Machine-Signature' => str_repeat('0', 64),
        ], ['post_id' => 'post-123']],
        'stale' => [[
            'X-Machine-Timestamp' => $stale,
            'X-Machine-Nonce' => $nonce,
            'X-Machine-Signature' => hash_hmac('sha256', $stale."\n".$nonce."\nPOST\n/api/v1/testing/machine\n".$body, 'task-nine-machine-secret'),
        ], ['post_id' => 'post-123']],
        'wrong path' => [[
            'X-Machine-Timestamp' => $fresh,
            'X-Machine-Nonce' => $nonce,
            'X-Machine-Signature' => hash_hmac('sha256', $fresh."\n".$nonce."\nPOST\n/api/v1/testing/other\n".$body, 'task-nine-machine-secret'),
        ], ['post_id' => 'post-123']],
        'wrong method' => [[
            'X-Machine-Timestamp' => $fresh,
            'X-Machine-Nonce' => $nonce,
            'X-Machine-Signature' => hash_hmac('sha256', $fresh."\n".$nonce."\nGET\n/api/v1/testing/machine\n".$body, 'task-nine-machine-secret'),
        ], ['post_id' => 'post-123']],
        'wrong body' => [[
            'X-Machine-Timestamp' => $fresh,
            'X-Machine-Nonce' => $nonce,
            'X-Machine-Signature' => hash_hmac('sha256', $fresh."\n".$nonce."\nPOST\n/api/v1/testing/machine\n{}", 'task-nine-machine-secret'),
        ], ['post_id' => 'post-123']],
    ];
});

it('rejects a signature when the exact query string is changed', function () {
    $timestamp = (string) now()->timestamp;
    $nonce = str_repeat('c', 64);
    $body = json_encode(['post_id' => 'post-123'], JSON_THROW_ON_ERROR);
    $signature = hash_hmac('sha256', $timestamp."\n".$nonce."\nPOST\n/api/v1/testing/machine?batch=1\n".$body, 'task-nine-machine-secret');

    $this->withHeaders([
        'X-Machine-Timestamp' => $timestamp,
        'X-Machine-Nonce' => $nonce,
        'X-Machine-Signature' => $signature,
    ])->postJson('/api/v1/testing/machine?batch=2', ['post_id' => 'post-123'])
        ->assertUnauthorized()->assertJsonPath('error.code', 'UNAUTHENTICATED');
});

it('rejects an exact signed request replay', function () {
    $timestamp = (string) now()->timestamp;
    $nonce = str_repeat('d', 64);
    $body = json_encode(['post_id' => 'post-123'], JSON_THROW_ON_ERROR);
    $signature = hash_hmac('sha256', $timestamp."\n".$nonce."\nPOST\n/api/v1/testing/machine\n".$body, 'task-nine-machine-secret');
    $headers = [
        'X-Machine-Timestamp' => $timestamp,
        'X-Machine-Nonce' => $nonce,
        'X-Machine-Signature' => $signature,
    ];

    $this->withHeaders($headers)->postJson('/api/v1/testing/machine', ['post_id' => 'post-123'])->assertOk();
    $this->withHeaders($headers)->postJson('/api/v1/testing/machine', ['post_id' => 'post-123'])
        ->assertUnauthorized()->assertJsonPath('error.code', 'UNAUTHENTICATED');
});

it('rejects a human session even with a valid machine signature', function () {
    $timestamp = (string) now()->timestamp;
    $nonce = str_repeat('e', 64);
    $body = json_encode([], JSON_THROW_ON_ERROR);
    $signature = hash_hmac('sha256', $timestamp."\n".$nonce."\nPOST\n/api/v1/testing/machine\n".$body, 'task-nine-machine-secret');

    $this->actingAs(User::factory()->create())->withHeaders([
        'X-Machine-Timestamp' => $timestamp,
        'X-Machine-Nonce' => $nonce,
        'X-Machine-Signature' => $signature,
    ])->postJson('/api/v1/testing/machine')
        ->assertUnauthorized()->assertJsonPath('error.code', 'UNAUTHENTICATED');
});

it('rejects an API credential even with a valid machine signature', function () {
    $timestamp = (string) now()->timestamp;
    $nonce = str_repeat('f', 64);
    $body = json_encode([], JSON_THROW_ON_ERROR);
    $signature = hash_hmac('sha256', $timestamp."\n".$nonce."\nPOST\n/api/v1/testing/machine\n".$body, 'task-nine-machine-secret');

    $this->withToken('ptsl_live_88888888888888888888')->withHeaders([
        'X-Machine-Timestamp' => $timestamp,
        'X-Machine-Nonce' => $nonce,
        'X-Machine-Signature' => $signature,
    ])->postJson('/api/v1/testing/machine')
        ->assertUnauthorized()->assertJsonPath('error.code', 'UNAUTHENTICATED');
});
