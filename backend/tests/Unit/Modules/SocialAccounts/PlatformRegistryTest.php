<?php

use App\Modules\Publishing\Contracts\SocialPublisher;
use App\Modules\SocialAccounts\Contracts\RefreshesSocialTokens;
use App\Modules\SocialAccounts\Contracts\SocialOAuthProvider;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Exceptions\PermanentPlatformFailure;
use App\Modules\SocialAccounts\Integrations\SocialPlatformRegistry;
use App\Modules\SocialAccounts\Queries\ListPlatformCapabilities;
use Tests\TestCase;

uses(TestCase::class);

it('provides explicit capabilities for every supported platform', function () {
    $capabilities = app(SocialPlatformRegistry::class)->all();

    expect($capabilities)->toHaveCount(count(SocialPlatform::cases()))
        ->and(array_map(
            fn ($capability): string => $capability->platform->value,
            $capabilities,
        ))->toBe(array_map(
            fn (SocialPlatform $platform): string => $platform->value,
            SocialPlatform::cases(),
        ));
});

it('returns capability DTOs from the platform query', function () {
    $platforms = app(ListPlatformCapabilities::class)->execute();
    $twitter = $platforms[0];

    expect($twitter->platform)->toBe(SocialPlatform::Twitter)
        ->and($twitter->maxContentLength)->toBe(280)
        ->and($twitter->supportsPublishing)->toBeTrue()
        ->and($twitter->toArray())->toMatchArray([
            'id' => 'twitter',
            'name' => 'Twitter / X',
            'max_content_length' => 280,
            'max_images' => 4,
            'max_videos' => 1,
            'status' => 'active',
        ]);
});

it('rejects an incomplete capability registry', function () {
    $twitter = app(SocialPlatformRegistry::class)->get(SocialPlatform::Twitter);

    expect(fn () => new SocialPlatformRegistry(['twitter' => $twitter]))
        ->toThrow(LogicException::class);
});

it('resolves the shared provider contracts from the application registry', function () {
    $registry = app(SocialPlatformRegistry::class);

    expect($registry->oauthProvider(SocialPlatform::Twitter))
        ->toBeInstanceOf(SocialOAuthProvider::class)
        ->and($registry->refreshProvider(SocialPlatform::Twitter))
        ->toBeInstanceOf(RefreshesSocialTokens::class)
        ->and($registry->publisherProvider(SocialPlatform::Twitter))
        ->toBeInstanceOf(SocialPublisher::class);
});

it('marks Snapchat capabilities as disabled until its production flow is approved', function () {
    $capability = app(SocialPlatformRegistry::class)->get(SocialPlatform::Snapchat);

    expect($capability->status)->toBe('disabled')
        ->and($capability->supportsOAuth)->toBeFalse()
        ->and($capability->supportsPublishing)->toBeFalse();
});

it('fails explicitly when a provider capability is not implemented', function () {
    $registry = app(SocialPlatformRegistry::class);

    expect(fn () => $registry->refreshProvider(SocialPlatform::Facebook))
        ->toThrow(PermanentPlatformFailure::class)
        ->and(fn () => $registry->publisherProvider(SocialPlatform::Snapchat))
        ->toThrow(PermanentPlatformFailure::class);
});
