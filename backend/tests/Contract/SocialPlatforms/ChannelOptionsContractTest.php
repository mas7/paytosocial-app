<?php

use App\Modules\SocialAccounts\Contracts\ListsChannelOptions;
use App\Modules\SocialAccounts\Data\PublishingChannel;
use App\Modules\SocialAccounts\Enums\ChannelKind;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Integrations\Instagram\InstagramIntegration;
use App\Modules\SocialAccounts\Integrations\Pinterest\PinterestIntegration;
use App\Modules\SocialAccounts\Integrations\TikTok\TikTokIntegration;
use App\Modules\SocialAccounts\Integrations\YouTube\YouTubeIntegration;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Contract\SocialPlatforms\ProviderDataset;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    foreach (ProviderDataset::all() as $name => $case) {
        config(["services.social.{$name}" => $case['config']]);
    }

    Http::swap(new Factory);
    Http::preventStrayRequests();
});

function optionsChannel(SocialPlatform $platform, string $externalId = 'account-1', ChannelKind $kind = ChannelKind::Profile): PublishingChannel
{
    return new PublishingChannel('channel-id', $platform, $kind, $externalId, 'Writer', 'writer', 'login-token');
}

it('lets the platforms with per-post options list them, and only those', function () {
    expect(new PinterestIntegration)->toBeInstanceOf(ListsChannelOptions::class)
        ->and(new YouTubeIntegration)->toBeInstanceOf(ListsChannelOptions::class)
        ->and(new TikTokIntegration)->toBeInstanceOf(ListsChannelOptions::class)
        ->and(new InstagramIntegration)->toBeInstanceOf(ListsChannelOptions::class);

    foreach (['twitter', 'linkedin', 'facebook', 'threads', 'snapchat'] as $name) {
        expect(new (ProviderDataset::all()[$name]['integration']))->not->toBeInstanceOf(ListsChannelOptions::class);
    }
});

it('lists every Pinterest board across bookmark pages', function () {
    Http::fake([
        'api.pinterest.com/v5/boards*' => Http::sequence()
            ->push(['items' => [['id' => 'board-1', 'name' => 'Recipes'], ['id' => 'board-2', 'name' => 'Kitchen']], 'bookmark' => 'page-2'])
            ->push(['items' => [['id' => 'board-3', 'name' => 'Bread']], 'bookmark' => null]),
    ]);

    $boards = (new PinterestIntegration)->options(optionsChannel(SocialPlatform::Pinterest), 'boards', []);

    expect($boards->name)->toBe('boards')
        ->and($boards->available)->toBeTrue()
        ->and($boards->reason)->toBeNull()
        ->and($boards->options)->toBe([
            ['value' => 'board-1', 'label' => 'Recipes'],
            ['value' => 'board-2', 'label' => 'Kitchen'],
            ['value' => 'board-3', 'label' => 'Bread'],
        ])
        ->and(json_encode($boards->toArray()))->not->toContain('login-token');
    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'page_size=250')
        && ! str_contains($request->url(), 'bookmark=')
        && $request->hasHeader('Authorization', 'Bearer login-token'));
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'bookmark=page-2'));
});

it('stops reading Pinterest boards after ten pages', function () {
    $page = 0;
    Http::fake(['api.pinterest.com/v5/boards*' => function () use (&$page) {
        $page++;

        return Http::response(['items' => [['id' => "board-{$page}", 'name' => "Board {$page}"]], 'bookmark' => "after-{$page}"]);
    }]);

    $boards = (new PinterestIntegration)->options(optionsChannel(SocialPlatform::Pinterest), 'boards', []);

    expect($boards->options)->toHaveCount(10)
        ->and($boards->options[9])->toBe(['value' => 'board-10', 'label' => 'Board 10']);
    Http::assertSentCount(10);
});

it('lists the sections of the chosen Pinterest board', function () {
    Http::fake([
        'api.pinterest.com/v5/boards/board-1/sections*' => ['items' => [['id' => 'section-1', 'name' => 'Sourdough'], ['id' => 'section-2', 'name' => 'Rye']], 'bookmark' => null],
    ]);

    $sections = (new PinterestIntegration)->options(optionsChannel(SocialPlatform::Pinterest), 'sections', ['board_id' => 'board-1']);

    expect($sections->name)->toBe('sections')
        ->and($sections->options)->toBe([
            ['value' => 'section-1', 'label' => 'Sourdough'],
            ['value' => 'section-2', 'label' => 'Rye'],
        ]);
    Http::assertSentCount(1);
});

it('lists the YouTube privacy choices without calling YouTube', function () {
    Http::fake();

    $privacy = (new YouTubeIntegration)->options(optionsChannel(SocialPlatform::YouTube, 'channel-1', ChannelKind::Channel), 'privacy', []);

    expect($privacy->available)->toBeTrue()
        ->and($privacy->options)->toBe([
            ['value' => 'public', 'label' => 'Public'],
            ['value' => 'unlisted', 'label' => 'Unlisted'],
            ['value' => 'private', 'label' => 'Private'],
        ]);
    Http::assertNothingSent();
});

it('asks TikTok for creator info with an empty JSON object, which it requires instead of an empty array', function () {
    Http::fake(['open.tiktokapis.com/v2/post/publish/creator_info/query/' => ['data' => ['privacy_level_options' => ['SELF_ONLY']], 'error' => ['code' => 'ok', 'message' => '']]]);

    (new TikTokIntegration)->options(optionsChannel(SocialPlatform::TikTok, 'tiktok-user'), 'creator_info', []);

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'creator_info/query') && $request->body() === '{}');
});

it('lists the TikTok creator\'s own privacy levels, profile and disabled interactions', function () {
    Http::fake([
        'open.tiktokapis.com/v2/post/publish/creator_info/query/' => [
            'data' => [
                'creator_avatar_url' => 'https://cdn.test/tiktok.jpg',
                'creator_username' => 'bakery',
                'creator_nickname' => 'Corner Bakery',
                'privacy_level_options' => ['PUBLIC_TO_EVERYONE', 'MUTUAL_FOLLOW_FRIENDS', 'FOLLOWER_OF_CREATOR', 'SELF_ONLY'],
                'comment_disabled' => false,
                'duet_disabled' => true,
                'stitch_disabled' => false,
                'max_video_post_duration_sec' => 600,
            ],
            'error' => ['code' => 'ok', 'message' => ''],
        ],
    ]);

    $info = (new TikTokIntegration)->options(optionsChannel(SocialPlatform::TikTok, 'tiktok-user'), 'creator_info', []);

    expect($info->available)->toBeTrue()
        ->and($info->options)->toBe([
            ['value' => 'PUBLIC_TO_EVERYONE', 'label' => 'Everyone'],
            ['value' => 'MUTUAL_FOLLOW_FRIENDS', 'label' => 'Friends'],
            ['value' => 'FOLLOWER_OF_CREATOR', 'label' => 'Followers'],
            ['value' => 'SELF_ONLY', 'label' => 'Only me'],
        ])
        ->and($info->creator)->toBe([
            'nickname' => 'Corner Bakery',
            'username' => 'bakery',
            'avatar_url' => 'https://cdn.test/tiktok.jpg',
            'max_video_post_duration_sec' => 600,
        ])
        ->and($info->interactions)->toBe(['comment_disabled' => false, 'duet_disabled' => true, 'stitch_disabled' => false]);
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer login-token'));
});

it('reports a TikTok creator who cannot post right now as unavailable, with the reason', function () {
    Http::fake([
        'open.tiktokapis.com/v2/post/publish/creator_info/query/' => ['data' => [], 'error' => ['code' => 'spam_risk_too_many_posts', 'message' => '']],
    ]);

    $info = (new TikTokIntegration)->options(optionsChannel(SocialPlatform::TikTok, 'tiktok-user'), 'creator_info', []);

    expect($info->available)->toBeFalse()
        ->and($info->reason)->toContain('spam_risk_too_many_posts')
        ->and($info->options)->toBe([]);
});

it('lists the Instagram post types without calling Instagram', function () {
    Http::fake();

    $types = (new InstagramIntegration)->options(optionsChannel(SocialPlatform::Instagram, 'ig-1', ChannelKind::BusinessAccount), 'post_types', []);

    expect($types->options)->toBe([
        ['value' => 'post', 'label' => 'Post'],
        ['value' => 'reel', 'label' => 'Reel'],
        ['value' => 'story', 'label' => 'Story'],
    ]);
    Http::assertNothingSent();
});
