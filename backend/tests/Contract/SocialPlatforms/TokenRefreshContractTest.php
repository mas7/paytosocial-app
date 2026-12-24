<?php

use App\Modules\SocialAccounts\Contracts\RefreshesSocialTokens;
use App\Modules\SocialAccounts\Data\TokenSet;
use App\Modules\SocialAccounts\Exceptions\AuthenticationExpired;
use App\Modules\SocialAccounts\Exceptions\RateLimited;
use App\Modules\SocialAccounts\Exceptions\TemporaryPlatformFailure;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Contract\SocialPlatforms\ProviderDataset;
use Tests\TestCase;

uses(TestCase::class);

it('refreshes tokens through every provider that advertises refresh support', function () {
    foreach (ProviderDataset::all() as $name => $case) {
        config(["services.social.{$name}" => $case['config']]);
        $integration = new $case['integration'];

        if (! $case['refreshable']) {
            expect($integration)->not->toBeInstanceOf(RefreshesSocialTokens::class);

            continue;
        }

        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake($case['refresh_fakes']);
        $tokens = $integration->refresh(new TokenSet(
            'old-access',
            'old-refresh',
            CarbonImmutable::now()->subMinute(),
            CarbonImmutable::now()->addMonth(),
        ));

        expect($tokens->accessToken())->toBe($case['refresh']['access'])
            ->and($tokens->refreshToken())->toBe($case['refresh']['refresh'])
            ->and($tokens->accessTokenExpiresAt())->toBeInstanceOf(CarbonImmutable::class);
    }
});

it('maps refresh failures without exposing provider response data', function () {
    $case = ProviderDataset::all()['twitter'];
    config(['services.social.twitter' => $case['config']]);
    $tokens = new TokenSet('old-access', 'old-refresh', null, null);
    $integration = new $case['integration'];

    Http::swap(new Factory);
    $failureStatus = 429;
    Http::fake(function () use (&$failureStatus) {
        return Http::response(['error' => 'secret-token-value'], $failureStatus);
    });
    expect(fn () => $integration->refresh($tokens))->toThrow(RateLimited::class);

    $failureStatus = 503;
    expect(fn () => $integration->refresh($tokens))->toThrow(TemporaryPlatformFailure::class);
});

it('keeps the short TikTok access-token lifetime separate from the refresh-token lifetime', function () {
    $case = ProviderDataset::all()['tiktok'];
    config(['services.social.tiktok' => $case['config']]);
    $this->travelTo(CarbonImmutable::parse('2026-10-09 12:00:00'));

    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake($case['refresh_fakes']);

    $tokens = (new $case['integration'])->refresh(new TokenSet('old-access', 'old-refresh', null, null));

    expect($tokens->accessTokenExpiresAt()?->toDateTimeString())->toBe('2026-10-10 12:00:00')
        ->and($tokens->refreshTokenExpiresAt()?->toDateTimeString())->toBe('2027-10-09 12:00:00');
});

it('renews an Instagram Login token with the token itself', function () {
    $case = ProviderDataset::instagramLogin();
    config(['services.social.instagram_login' => $case['config']]);
    $this->travelTo(CarbonImmutable::parse('2026-10-15 09:00:00'));
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake($case['refresh_fakes']);

    $tokens = (new $case['integration'])->refresh(new TokenSet('ig-current', null, CarbonImmutable::now()->addDays(10), null));

    expect($tokens->accessToken())->toBe('ig-refreshed')
        ->and($tokens->refreshToken())->toBeNull()
        ->and($tokens->accessTokenExpiresAt()?->toDateTimeString())->toBe('2026-12-14 09:00:00');
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://graph.instagram.com/refresh_access_token?')
        && str_contains($request->url(), 'grant_type=ig_refresh_token')
        && str_contains($request->url(), 'access_token=ig-current'));
});

it('reports a rejected Instagram Login token (Graph error 190) as expired authentication', function () {
    $case = ProviderDataset::instagramLogin();
    config(['services.social.instagram_login' => $case['config']]);
    Http::swap(new Factory);
    Http::fake(['graph.instagram.com/refresh_access_token*' => Http::response(['error' => ['code' => 190, 'message' => 'Error validating access token']], 400)]);

    expect(fn () => (new $case['integration'])->refresh(new TokenSet('ig-current', null, null, null)))
        ->toThrow(AuthenticationExpired::class);
});
