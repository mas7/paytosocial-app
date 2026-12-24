<?php

use App\Logging\RedactSensitiveContext;
use App\Logging\SensitiveDataRedactor;
use App\Modules\Notifications\Notifications\ContactMessageNotification;
use App\Modules\Notifications\Notifications\SubscriptionPaymentActionRequiredNotification;
use App\Modules\Notifications\Notifications\WebhookEndpointFailedNotification;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->logPath = storage_path('logs/redaction-'.Str::random(8).'.log');
    config([
        'logging.channels.redaction_test' => ['driver' => 'single', 'path' => $this->logPath, 'tap' => [RedactSensitiveContext::class]],
        'logging.default' => 'redaction_test',
    ]);
    Log::forgetChannel('redaction_test');
});

afterEach(fn () => @unlink($this->logPath));

function logged(): string
{
    return (string) @file_get_contents(test()->logPath);
}

it('removes secrets from log messages', function (string $secret, string $line) {
    Log::error($line);

    expect(logged())->toContain('[REDACTED]')->not->toContain($secret);
})->with([
    'bearer token' => ['eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxIn0.c2lnbmF0dXJl', 'Authorization: Bearer eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxIn0.c2lnbmF0dXJl'],
    'stripe secret key' => ['sk_live_51Habc', 'Stripe key sk_live_51Habc was rejected'],
    'stripe signature' => ['t=1700000000,v1=5257a869e7ecebeda32affa62cdca3fa', 'Stripe-Signature: t=1700000000,v1=5257a869e7ecebeda32affa62cdca3fa'],
    'webhook secret' => ['whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw', 'secret whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw'],
    'api key' => ['ptsl_live_abcdef123456', 'key ptsl_live_abcdef123456 used'],
    'access token in URL' => ['EAAB999xyz', 'GET https://graph.facebook.com/me?access_token=EAAB999xyz&fields=id'],
    'client secret in URL' => ['shh-secret', 'POST /oauth?client_id=1&client_secret=shh-secret'],
    'OAuth code and state' => ['AQDcode123', 'callback?code=AQDcode123&state=state456'],
    'PKCE verifier' => ['verifier-abcdefghijklmnop', 'code_verifier=verifier-abcdefghijklmnop'],
    'card number' => ['4242424242424242', 'card 4242 4242 4242 4242 declined'],
]);

it('removes sensitive keys from log context, including request headers', function () {
    Log::warning('Upstream call failed', [
        'headers' => ['Authorization' => ['Bearer raw-token-1'], 'Cookie' => ['session=raw-cookie'], 'Accept' => ['application/json']],
        'oauth' => ['state' => 'raw-state', 'code_verifier' => 'raw-verifier', 'redirect_uri' => 'https://app.test/cb'],
        'refresh_token' => 'raw-refresh',
        'payment' => ['card' => ['number' => '4000056655665556', 'exp_month' => 12], 'pm_last_four' => '5556'],
        'webhook' => ['secret' => 'whsec_raw', 'url' => 'https://hooks.example.com'],
    ]);

    $log = logged();
    foreach (['raw-token-1', 'raw-cookie', 'raw-state', 'raw-verifier', 'raw-refresh', '4000056655665556', 'whsec_raw'] as $secret) {
        expect($log)->not->toContain($secret);
    }
    expect($log)->toContain('application/json')->toContain('https://hooks.example.com');
});

it('removes secrets from exceptions reported during HTTP requests', function () {
    Route::get('/_test/explode', fn () => throw new RuntimeException('Provider said Bearer sk_live_leaky for https://x.test/?access_token=EAAleak'))->middleware('api');

    $this->getJson('/_test/explode')->assertServerError();

    expect(logged())->toContain('RuntimeException')->not->toContain('sk_live_leaky')->not->toContain('EAAleak');
});

it('removes secrets from failed job records', function () {
    app('queue.failer')->log('redis', 'webhooks', json_encode(['uuid' => (string) Str::uuid(), 'displayName' => 'X']), new RuntimeException('token=leaky-token-123 failed'));

    expect(DB::table('failed_jobs')->value('exception'))->toContain('[REDACTED]')->not->toContain('leaky-token-123');
});

it('applies redaction to every configured log channel', function () {
    foreach (['single', 'daily', 'stderr', 'syslog', 'errorlog'] as $channel) {
        expect(config("logging.channels.{$channel}.tap"))->toContain(RedactSensitiveContext::class);
    }
});

it('encrypts queued notifications that carry secrets or personal data', function (string $notification) {
    expect(is_subclass_of($notification, ShouldBeEncrypted::class))->toBeTrue();
})->with([
    SubscriptionPaymentActionRequiredNotification::class,
    WebhookEndpointFailedNotification::class,
    ContactMessageNotification::class,
]);

it('leaves ordinary text alone', function () {
    expect(app(SensitiveDataRedactor::class)->redactString('Post 9f1c published to twitter at 2026-10-10 12:00, 3 accounts, order 123456'))
        ->toBe('Post 9f1c published to twitter at 2026-10-10 12:00, 3 accounts, order 123456');
});
