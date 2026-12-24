<?php

use App\Modules\SocialAccounts\Contracts\ListsDestinations;
use App\Modules\SocialAccounts\Data\ConnectionCredentials;
use App\Modules\SocialAccounts\Data\Destination;
use App\Modules\SocialAccounts\Data\TokenSet;
use App\Modules\SocialAccounts\Enums\ConnectionProvider;
use App\Modules\SocialAccounts\Integrations\Facebook\FacebookIntegration;
use App\Modules\SocialAccounts\Integrations\Facebook\FacebookPages;
use App\Modules\SocialAccounts\Integrations\LinkedIn\LinkedInIntegration;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Contract\SocialPlatforms\ProviderDataset;
use Tests\TestCase;

uses(TestCase::class);

function destinationCredentials(array $case, array $scopes = []): ConnectionCredentials
{
    return new ConnectionCredentials(
        ConnectionProvider::from($case['login']['provider']),
        $case['login']['id'],
        $scopes === [] ? $case['destination_scopes'] : $scopes,
        new TokenSet('user-access-token', null, null, null),
    );
}

/** @param list<Destination> $destinations */
function destinationRows(array $destinations): array
{
    return array_map(fn (Destination $destination): array => [
        'external_id' => $destination->externalId,
        'kind' => $destination->kind->value,
        'name' => $destination->name,
        'handle' => $destination->handle,
        'can_publish' => $destination->canPublish,
    ], $destinations);
}

it('lists what every login can publish to from recorded provider responses', function () {
    foreach (ProviderDataset::all() as $name => $case) {
        $integration = new $case['integration'];

        if ($name === 'snapchat') {
            expect($integration)->not->toBeInstanceOf(ListsDestinations::class);

            continue;
        }

        config(["services.social.{$name}" => $case['config']]);
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake($case['destination_fakes']);

        $destinations = $integration->destinations(destinationCredentials($case));

        expect(destinationRows($destinations))->toBe($case['destinations'], $name);

        foreach ($destinations as $destination) {
            expect($destination->platform)->toBe($case['platform'])
                ->and($destination->canPublish || is_string($destination->reason))->toBeTrue("{$name} gives a reason when it cannot publish")
                ->and(json_encode($destination->toArray()))->not->toContain('token');
        }
    }
});

it('lists exactly one destination for single-destination logins', function (string $name) {
    $case = ProviderDataset::all()[$name];
    config(["services.social.{$name}" => $case['config']]);
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake($case['destination_fakes']);

    expect((new $case['integration'])->destinations(destinationCredentials($case)))->toHaveCount(1);
})->with(['youtube', 'pinterest', 'tiktok', 'twitter', 'threads']);

it('follows Facebook paging and adds Business Manager Pages once, each with its own Page token', function () {
    $case = ProviderDataset::all()['facebook'];
    config(['services.social.facebook' => $case['config']]);
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake($case['destination_fakes']);

    $destinations = collect((new FacebookIntegration)->destinations(destinationCredentials($case)))->keyBy('externalId');

    expect($destinations->keys()->all())->toBe(['page-1', 'page-2', 'page-3'])
        ->and($destinations['page-1']->accessToken())->toBe('page-1-token')
        ->and($destinations['page-3']->accessToken())->toBe('page-3-token')
        ->and($destinations['page-2']->canPublish)->toBeFalse()
        ->and($destinations['page-2']->reason)->toBe('You need the Create content task on this Page');
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'after=cursor-1')
        && $request->hasHeader('Authorization', 'Bearer user-access-token'));
});

it('still lists the /me/accounts Pages when Business Manager cannot be read', function () {
    $case = ProviderDataset::all()['facebook'];
    config(['services.social.facebook' => $case['config']]);
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake([
        'graph.facebook.com/v21.0/me/accounts*' => ['data' => [
            ['id' => 'page-1', 'name' => 'Page One', 'access_token' => 'page-1-token', 'tasks' => ['CREATE_CONTENT']],
        ]],
        'graph.facebook.com/v21.0/me/businesses*' => Http::response(['error' => ['code' => 200]], 403),
    ]);

    expect(array_map(fn (Destination $destination): string => $destination->externalId, (new FacebookIntegration)->destinations(destinationCredentials($case))))
        ->toBe(['page-1']);
});

it('gives each Instagram business account the token of its Facebook Page', function () {
    $case = ProviderDataset::all()['instagram'];
    config(['services.social.instagram' => $case['config']]);
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake($case['destination_fakes']);

    $destinations = (new $case['integration'])->destinations(destinationCredentials($case));

    expect($destinations)->toHaveCount(1)
        ->and($destinations[0]->accessToken())->toBe('page-1-token');
});

it('lets LinkedIn Organizations be published to once the login has w_organization_social', function () {
    $case = ProviderDataset::all()['linkedin'];
    config(['services.social.linkedin' => $case['config']]);
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake($case['destination_fakes']);

    $withoutApproval = (new LinkedInIntegration)->destinations(destinationCredentials($case));
    Http::swap(new Factory);
    Http::fake(ProviderDataset::all()['linkedin']['destination_fakes']);
    $withApproval = (new LinkedInIntegration)->destinations(destinationCredentials($case, ['openid', 'w_member_social', 'w_organization_social']));

    expect($withoutApproval[1]->canPublish)->toBeFalse()
        ->and($withoutApproval[1]->reason)->toContain('Community Management')
        ->and($withApproval[1]->canPublish)->toBeTrue()
        ->and($withApproval[1]->reason)->toBeNull();
});

it('stops asking Graph for Business Manager Pages after a fixed number of requests', function () {
    $case = ProviderDataset::all()['facebook'];
    config(['services.social.facebook' => $case['config']]);
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake([
        'graph.facebook.com/v21.0/me/accounts*' => ['data' => [
            ['id' => 'page-1', 'name' => 'Page One', 'access_token' => 'page-1-token', 'tasks' => ['CREATE_CONTENT']],
        ]],
        'graph.facebook.com/v21.0/me/businesses*' => ['data' => array_map(fn (int $i): array => ['id' => "biz-{$i}"], range(1, 100))],
        'graph.facebook.com/v21.0/biz-*' => fn (Request $request) => Http::response(['data' => [
            ['id' => 'page-'.md5($request->url()), 'name' => 'Client Page', 'access_token' => 'token', 'tasks' => ['CREATE_CONTENT']],
        ]]),
    ]);

    $destinations = (new FacebookIntegration)->destinations(destinationCredentials($case));

    expect(count(Http::recorded()))->toBe(FacebookPages::MAX_REQUESTS)
        // /me/accounts and /me/businesses use two requests; each of the other 48 returns one Page.
        ->and($destinations[0]->externalId)->toBe('page-1')
        ->and(count($destinations))->toBe(1 + FacebookPages::MAX_REQUESTS - 2);
});

it('lists the one account an Instagram Login reaches, publishable only when it is professional', function (string $accountType, bool $canPublish) {
    $case = ProviderDataset::instagramLogin();
    config(['services.social.instagram_login' => $case['config']]);
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['graph.instagram.com/v21.0/me*' => [...$case['me'], 'account_type' => $accountType]]);

    $destinations = (new $case['integration'])->destinations(new ConnectionCredentials(
        ConnectionProvider::InstagramLogin, '17841400000000001', ['instagram_business_basic'], new TokenSet('ig-login-token', null, null, null),
    ));

    expect($destinations)->toHaveCount(1)
        ->and(destinationRows($destinations))->toBe([['external_id' => '17841400000000001', 'kind' => 'business_account', 'name' => 'Studio', 'handle' => 'studio', 'can_publish' => $canPublish]])
        ->and($destinations[0]->platform->value)->toBe('instagram')
        ->and($destinations[0]->accessToken())->toBeNull()
        ->and($destinations[0]->reason)->toBe($canPublish ? null : 'Switch this Instagram account to a professional (Business or Creator) account');
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer ig-login-token'));
})->with([
    'business' => ['BUSINESS', true],
    'creator' => ['MEDIA_CREATOR', true],
    'personal' => ['PERSONAL', false],
]);
