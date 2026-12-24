<?php

use App\Modules\SocialAccounts\Data\TokenSet;
use Carbon\CarbonImmutable;
use Tests\TestCase;

uses(TestCase::class);

it('keeps token values typed without exposing them through json serialization', function () {
    $accessExpiresAt = CarbonImmutable::parse('2026-10-01 12:00:00', 'UTC');
    $refreshExpiresAt = CarbonImmutable::parse('2026-12-01 12:00:00', 'UTC');
    $tokens = new TokenSet(
        accessToken: 'access-secret',
        refreshToken: 'refresh-secret',
        accessTokenExpiresAt: $accessExpiresAt,
        refreshTokenExpiresAt: $refreshExpiresAt,
    );

    expect($tokens->accessToken())->toBe('access-secret')
        ->and($tokens->refreshToken())->toBe('refresh-secret')
        ->and($tokens->accessTokenExpiresAt())->toEqual($accessExpiresAt)
        ->and($tokens->refreshTokenExpiresAt())->toEqual($refreshExpiresAt)
        ->and(json_encode($tokens))->toBe('{}');
});
