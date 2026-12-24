<?php

use App\Modules\Publishing\Contracts\ConfirmsPublication;
use App\Modules\Publishing\Contracts\SocialPublisher;
use App\Modules\SocialAccounts\Contracts\ListsChannelOptions;
use App\Modules\SocialAccounts\Contracts\ListsDestinations;
use App\Modules\SocialAccounts\Contracts\RefreshesSocialTokens;
use App\Modules\SocialAccounts\Contracts\SocialOAuthProvider;
use App\Modules\SocialAccounts\Data\ChannelOptions;

it('keeps integration contracts independent from http and database infrastructure', function () {
    $contracts = [SocialOAuthProvider::class, ListsDestinations::class, ListsChannelOptions::class, RefreshesSocialTokens::class, SocialPublisher::class, ConfirmsPublication::class];

    foreach ($contracts as $contract) {
        $source = file_get_contents((new ReflectionClass($contract))->getFileName());

        expect($source)->not->toContain('Http\\Controllers')
            ->and($source)->not->toContain('Illuminate\\Database');
    }
});

it('uses the typed provider contract signatures', function () {
    $oauth = new ReflectionClass(SocialOAuthProvider::class);
    $destinations = new ReflectionClass(ListsDestinations::class);
    $refresh = new ReflectionClass(RefreshesSocialTokens::class);
    $publisher = new ReflectionClass(SocialPublisher::class);
    $options = new ReflectionClass(ListsChannelOptions::class);

    expect($oauth->getMethod('authorizationUrl')->getReturnType()?->__toString())->toBe('string')
        ->and($oauth->getMethod('exchangeCode')->getReturnType()?->__toString())->toBe('App\\Modules\\SocialAccounts\\Data\\ConnectedLogin')
        ->and($destinations->getMethod('destinations')->getParameters()[0]->getType()?->__toString())->toBe('App\\Modules\\SocialAccounts\\Data\\ConnectionCredentials')
        ->and($destinations->getMethod('destinations')->getReturnType()?->__toString())->toBe('array')
        ->and($refresh->getMethod('refresh')->getReturnType()?->__toString())->toBe('App\\Modules\\SocialAccounts\\Data\\TokenSet')
        ->and($publisher->getMethod('publish')->getParameters()[0]->getType()?->__toString())->toBe('App\\Modules\\SocialAccounts\\Data\\PublishingChannel')
        ->and($publisher->getMethod('publish')->getReturnType()?->__toString())->toBe('App\\Modules\\Publishing\\Data\\PublishResult')
        ->and($options->getMethod('options')->getParameters()[0]->getType()?->__toString())->toBe('App\\Modules\\SocialAccounts\\Data\\PublishingChannel')
        ->and($options->getMethod('options')->getReturnType()?->__toString())->toBe('App\\Modules\\SocialAccounts\\Data\\ChannelOptions');
});

it('keeps tokens out of the channel options data', function () {
    $properties = array_map(fn (ReflectionProperty $property): string => $property->getName(), (new ReflectionClass(ChannelOptions::class))->getProperties());

    expect($properties)->toBe(['name', 'available', 'reason', 'options', 'creator', 'interactions']);
});
