<?php

use App\Modules\SocialAccounts\Exceptions\AuthenticationExpired;
use App\Modules\SocialAccounts\Exceptions\PermanentPlatformFailure;
use App\Modules\SocialAccounts\Integrations\Support\ProviderHttp;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(fn () => Log::spy());

/** @return array<string, mixed> The context of the one provider-failure warning. */
function providerFailureContext(): array
{
    $context = null;
    Log::shouldHaveReceived('warning')->once()->withArgs(function (string $message, array $logged) use (&$context): bool {
        $context = $logged;

        return $message === 'Social platform request failed.';
    });

    return $context;
}

it('logs the provider status and its own error fields when a call fails', function () {
    Http::fake(['api.x.com/2/oauth2/token' => Http::response(['error' => 'unauthorized_client', 'error_description' => 'Missing valid authorization header'], 401)]);

    expect(fn () => ProviderHttp::postForm('https://api.x.com/2/oauth2/token', ['code' => 'one-time-code', 'client_secret' => 'super-secret-value'], ['Authorization' => 'Basic c2VjcmV0']))
        ->toThrow(AuthenticationExpired::class);

    $context = providerFailureContext();
    expect($context)->toMatchArray([
        'provider' => 'api.x.com',
        'path' => '/2/oauth2/token',
        'status' => 401,
        'provider_error' => ['error' => 'unauthorized_client', 'error_description' => 'Missing valid authorization header'],
    ])->and(json_encode($context))->not->toContain('super-secret-value')->not->toContain('one-time-code')->not->toContain('c2VjcmV0');
});

it('reads nested error objects and never logs the query string', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Invalid OAuth access token.', 'type' => 'OAuthException', 'code' => 190, 'fbtrace_id' => 'trace']], 400)]);

    expect(fn () => ProviderHttp::get('https://graph.facebook.com/v21.0/me?access_token=EAAB-secret-token&fields=id'))
        ->toThrow(PermanentPlatformFailure::class);

    $context = providerFailureContext();
    expect($context['path'])->toBe('/v21.0/me')
        ->and($context['provider_error'])->toBe(['message' => 'Invalid OAuth access token.', 'type' => 'OAuthException', 'provider_code' => 190])
        ->and(json_encode($context))->not->toContain('EAAB-secret-token');
});

it('keeps a short excerpt of a non-JSON error body', function () {
    Http::fake(['api.linkedin.com/*' => Http::response('<html><body>Service Unavailable</body></html>', 503)]);

    expect(fn () => ProviderHttp::get('https://api.linkedin.com/v2/userinfo'))->toThrow(Exception::class);

    expect(providerFailureContext()['provider_error'])->toBe(['body' => 'Service Unavailable']);
});

it('keeps the reason X gives for refusing a client', function () {
    Http::fake(['api.twitter.com/*' => Http::response([
        'title' => 'Client Forbidden',
        'detail' => 'When authenticating requests to the X API v2 endpoints, you must use keys and tokens from a developer App that is attached to a Project.',
        'reason' => 'client-not-enrolled',
        'registration_url' => 'https://developer.x.com/en/portal/projects-and-apps',
        'type' => 'https://api.x.com/2/problems/client-forbidden',
        'required_enrollment' => 'Appropriate Level of API Access',
    ], 403)]);

    expect(fn () => ProviderHttp::get('https://api.twitter.com/2/users/me'))->toThrow(PermanentPlatformFailure::class);

    expect(providerFailureContext()['provider_error'])->toMatchArray([
        'reason' => 'client-not-enrolled',
        'required_enrollment' => 'Appropriate Level of API Access',
    ]);
});
