<?php

use App\Modules\SocialAccounts\Data\ConnectedLogin;
use App\Modules\SocialAccounts\Enums\ConnectionProvider;
use App\Modules\SocialAccounts\Exceptions\AuthenticationExpired;
use App\Modules\SocialAccounts\Exceptions\PermanentPlatformFailure;
use App\Modules\SocialAccounts\Exceptions\RateLimited;
use App\Modules\SocialAccounts\Exceptions\TemporaryPlatformFailure;
use App\Modules\SocialAccounts\Models\SocialOAuthAttempt;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Contract\SocialPlatforms\ProviderDataset;
use Tests\TestCase;

uses(TestCase::class);

it('exposes a provider-specific authorization request', function () {
    foreach (ProviderDataset::all() as $name => $case) {
        config(["services.social.{$name}" => $case['config']]);

        $attempt = (new SocialOAuthAttempt)->forceFill([
            'platform' => $case['platform'],
            'pkce_verifier' => 'test-verifier',
        ])->withRawState('test-state');

        $integration = new $case['integration'];

        if ($name === 'snapchat') {
            expect(fn () => $integration->authorizationUrl($attempt))
                ->toThrow(PermanentPlatformFailure::class);

            continue;
        }

        $url = $integration->authorizationUrl($attempt);
        $query = parse_url($url, PHP_URL_QUERY);
        parse_str(is_string($query) ? $query : '', $parameters);

        expect($url)
            ->toContain($case['authorization_host'])
            ->toContain($case['authorization_path'])
            ->and($parameters['state'] ?? null)->toBe('test-state')
            ->and($parameters['scope'] ?? null)->toContain($case['authorization_scope'])
            ->and($parameters['code_challenge'] ?? null)->toBe(match ($name) {
                'twitter' => $attempt->pkceChallenge(),
                // TikTok takes the SHA-256 of the verifier as hex, not base64url
                'tiktok' => hash('sha256', 'test-verifier'),
                default => null,
            })
            ->and($parameters['code_challenge_method'] ?? null)->toBe(in_array($name, ['twitter', 'tiktok'], true) ? 'S256' : null);
    }
});

it('normalizes the provider OAuth callback into the login', function () {
    foreach (ProviderDataset::all() as $name => $case) {
        if ($name === 'snapchat') {
            continue;
        }

        config(["services.social.{$name}" => $case['config']]);
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake($case['oauth_fakes']);

        $attempt = (new SocialOAuthAttempt)->forceFill([
            'platform' => $case['platform'],
            'pkce_verifier' => 'test-verifier',
        ])->withRawState('test-state');

        $login = (new $case['integration'])->exchangeCode('authorization-code', $attempt);

        expect($login)->toBeInstanceOf(ConnectedLogin::class)
            ->and($login->provider)->toBe(ConnectionProvider::from($case['login']['provider']), $name)
            ->and($login->remoteUserId)->toBe($case['login']['id'], $name)
            ->and($login->name)->toBe($case['login']['name'], $name)
            ->and($login->scopes)->not->toBeEmpty()
            ->and($login->tokens()->accessToken())->not->toBe('')
            ->and($login->tokens()->accessToken())->not->toContain('secret');
    }
});

it('proves the TikTok sign-in with the verifier when exchanging the code', function () {
    $tiktok = ProviderDataset::all()['tiktok'];
    config(['services.social.tiktok' => $tiktok['config']]);
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake($tiktok['oauth_fakes']);
    $attempt = (new SocialOAuthAttempt)->forceFill(['platform' => $tiktok['platform'], 'pkce_verifier' => 'test-verifier'])->withRawState('test-state');

    (new $tiktok['integration'])->exchangeCode('authorization-code', $attempt);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'open.tiktokapis.com/v2/oauth/token/')
        && ($request->data()['code_verifier'] ?? null) === 'test-verifier');
});

it('keeps the scopes the provider reports as granted', function () {
    $linkedIn = ProviderDataset::all()['linkedin'];
    config(['services.social.linkedin' => $linkedIn['config']]);
    Http::swap(new Factory);
    Http::fake($linkedIn['oauth_fakes']);
    $attempt = (new SocialOAuthAttempt)->forceFill(['platform' => $linkedIn['platform']])->withRawState('test-state');

    expect((new $linkedIn['integration'])->exchangeCode('authorization-code', $attempt)->scopes)
        ->toBe(['email', 'openid', 'profile', 'r_organization_admin', 'w_member_social']);

    $facebook = ProviderDataset::all()['facebook'];
    config(['services.social.facebook' => $facebook['config']]);
    Http::swap(new Factory);
    Http::fake($facebook['oauth_fakes']);
    $attempt = (new SocialOAuthAttempt)->forceFill(['platform' => $facebook['platform']])->withRawState('test-state');

    expect((new $facebook['integration'])->exchangeCode('authorization-code', $attempt)->scopes)
        ->toBe(['pages_show_list', 'pages_manage_posts', 'public_profile']);
});

it('maps provider authentication, rate, and transient failures to domain exceptions', function () {
    $case = ProviderDataset::all()['twitter'];
    config(['services.social.twitter' => $case['config']]);
    $attempt = (new SocialOAuthAttempt)->forceFill([
        'platform' => $case['platform'],
        'pkce_verifier' => 'test-verifier',
    ])->withRawState('test-state');
    $integration = new $case['integration'];

    $failureStatus = 401;
    Http::swap(new Factory);
    Http::fake(function () use (&$failureStatus) {
        return Http::response(['error' => 'secret-token-value'], $failureStatus);
    });
    expect(fn () => $integration->exchangeCode('authorization-code', $attempt))
        ->toThrow(AuthenticationExpired::class);

    $failureStatus = 429;
    expect(fn () => $integration->exchangeCode('authorization-code', $attempt))
        ->toThrow(RateLimited::class);

    $failureStatus = 503;
    expect(fn () => $integration->exchangeCode('authorization-code', $attempt))
        ->toThrow(TemporaryPlatformFailure::class);
});

it('asks Facebook for business_management so Business Manager Pages can be listed', function () {
    $case = ProviderDataset::all()['facebook'];
    config(['services.social.facebook' => $case['config']]);
    $attempt = (new SocialOAuthAttempt)->forceFill(['platform' => $case['platform']])->withRawState('test-state');

    $query = parse_url((new $case['integration'])->authorizationUrl($attempt), PHP_URL_QUERY);
    parse_str(is_string($query) ? $query : '', $parameters);

    expect(explode(' ', (string) ($parameters['scope'] ?? '')))->toContain('business_management', 'pages_manage_posts');
});

it('requests the Twitter media.write scope needed for media uploads', function () {
    $case = ProviderDataset::all()['twitter'];
    config(['services.social.twitter' => $case['config']]);

    $attempt = (new SocialOAuthAttempt)->forceFill([
        'platform' => $case['platform'],
        'pkce_verifier' => 'test-verifier',
    ])->withRawState('test-state');

    $query = parse_url((new $case['integration'])->authorizationUrl($attempt), PHP_URL_QUERY);
    parse_str(is_string($query) ? $query : '', $parameters);

    expect(explode(' ', (string) ($parameters['scope'] ?? '')))->toContain('media.write');
});

it('asks Instagram Login for the business basic and content publish scopes', function () {
    $case = ProviderDataset::instagramLogin();
    config(['services.social.instagram_login' => $case['config']]);
    $attempt = (new SocialOAuthAttempt)->forceFill(['platform' => 'instagram', 'provider' => 'instagram_login'])->withRawState('test-state');

    $url = (new $case['integration'])->authorizationUrl($attempt);
    parse_str((string) parse_url($url, PHP_URL_QUERY), $parameters);

    expect($url)->toStartWith('https://www.instagram.com/oauth/authorize?')
        ->and($parameters)->toMatchArray([
            'client_id' => 'ig-login-app',
            'redirect_uri' => 'https://app.test/oauth/instagram/callback',
            'response_type' => 'code',
            'state' => 'test-state',
            'scope' => 'instagram_business_basic,instagram_business_content_publish',
        ]);
});

it('exchanges an Instagram Login code for a long-lived token and the professional account', function (array $tokenResponse) {
    $case = ProviderDataset::instagramLogin();
    config(['services.social.instagram_login' => $case['config']]);
    $this->travelTo(CarbonImmutable::parse('2026-10-15 09:00:00'));
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['api.instagram.com/oauth/access_token' => $tokenResponse, ...$case['oauth_fakes']]);
    $attempt = (new SocialOAuthAttempt)->forceFill(['platform' => 'instagram', 'provider' => 'instagram_login'])->withRawState('test-state');

    $login = (new $case['integration'])->exchangeCode('authorization-code', $attempt);

    expect($login->provider)->toBe(ConnectionProvider::InstagramLogin)
        ->and($login->remoteUserId)->toBe('17841400000000001')
        ->and($login->name)->toBe('Studio')
        ->and($login->avatarUrl)->toBe('https://cdn.test/ig.jpg')
        ->and($login->scopes)->toBe(['instagram_business_basic', 'instagram_business_content_publish'])
        ->and($login->tokens()->accessToken())->toBe('ig-long')
        ->and($login->tokens()->refreshToken())->toBeNull()
        ->and($login->tokens()->accessTokenExpiresAt()?->toDateTimeString())->toBe('2026-12-14 08:59:04');
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.instagram.com/oauth/access_token'
        && $request->data() === ['client_id' => 'ig-login-app', 'client_secret' => 'ig-login-secret', 'grant_type' => 'authorization_code', 'redirect_uri' => 'https://app.test/oauth/instagram/callback', 'code' => 'authorization-code']);
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://graph.instagram.com/access_token?')
        && str_contains($request->url(), 'grant_type=ig_exchange_token')
        && str_contains($request->url(), 'access_token=ig-short'));
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://graph.instagram.com/v21.0/me?fields=user_id,username,name,profile_picture_url,account_type')
        && $request->hasHeader('Authorization', 'Bearer ig-long'));
})->with(fn (): array => array_map(fn (array $shape): array => [$shape], ProviderDataset::instagramLogin()['token_shapes']));

it('keeps the 60-day default when Instagram does not say how long the token lasts', function () {
    $case = ProviderDataset::instagramLogin();
    config(['services.social.instagram_login' => $case['config']]);
    $this->travelTo(CarbonImmutable::parse('2026-10-15 09:00:00'));
    Http::swap(new Factory);
    Http::fake([
        'api.instagram.com/oauth/access_token' => $case['token_shapes']['flat'],
        'graph.instagram.com/access_token*' => ['access_token' => 'ig-long'],
        'graph.instagram.com/v21.0/me*' => $case['me'],
    ]);
    $attempt = (new SocialOAuthAttempt)->forceFill(['platform' => 'instagram', 'provider' => 'instagram_login'])->withRawState('test-state');

    expect((new $case['integration'])->exchangeCode('code', $attempt)->tokens()->accessTokenExpiresAt()?->toDateTimeString())->toBe('2026-12-14 09:00:00');
});
