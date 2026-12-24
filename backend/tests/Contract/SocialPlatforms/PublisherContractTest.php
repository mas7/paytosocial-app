<?php

use App\Modules\Publishing\Data\PublishPayload;
use App\Modules\SocialAccounts\Data\PublishingChannel;
use App\Modules\SocialAccounts\Enums\ChannelKind;
use App\Modules\SocialAccounts\Enums\ConnectionProvider;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Exceptions\AuthenticationExpired;
use App\Modules\SocialAccounts\Exceptions\InvalidPlatformPayload;
use App\Modules\SocialAccounts\Exceptions\InvalidPublishRequest;
use App\Modules\SocialAccounts\Exceptions\PermanentPlatformFailure;
use App\Modules\SocialAccounts\Exceptions\PublicationNotStarted;
use App\Modules\SocialAccounts\Integrations\Instagram\InstagramIntegration;
use App\Modules\SocialAccounts\Integrations\Threads\ThreadsIntegration;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\Contract\SocialPlatforms\ProviderDataset;
use Tests\TestCase;

uses(TestCase::class);

it('publishes through every enabled provider and returns a normalized result', function () {
    foreach (ProviderDataset::all() as $name => $case) {
        config(["services.social.{$name}" => $case['config']]);
        $integration = new $case['integration'];
        $channel = publishingChannel(
            $case['platform'],
            $case['channel']['external_id'] ?? 'account-1',
            ChannelKind::from($case['channel']['kind'] ?? 'profile'),
            $case['channel']['handle'] ?? 'writer',
        );

        if ($name === 'snapchat') {
            expect(fn () => $integration->publish(
                $channel,
                new PublishPayload('A post', ['https://cdn.test/image.jpg'], $case['publish_settings']),
                'publish-key',
            ))->toThrow(PermanentPlatformFailure::class);

            continue;
        }

        Http::swap(new Factory);
        $fakes = $case['publish_fakes'];
        $fakes['cdn.test/*'] = fn (Request $request) => Http::response('media', 200, [
            'Content-Type' => str_ends_with($request->url(), '.mp4') ? 'video/mp4' : 'image/jpeg',
        ]);
        Http::preventStrayRequests();
        Http::fake($fakes);
        $result = $integration->publish(
            $channel,
            new PublishPayload('A post', $case['publish_media'] ?? ['https://cdn.test/image.jpg'], $case['publish_settings']),
            'publish-key',
        );

        if (isset($case['publish']['processing'])) {
            expect($result->isProcessing())->toBeTrue()
                ->and($result->providerReference)->toBe($case['publish']['processing']);

            continue;
        }

        expect($result->platformPostId)->toBe($case['publish']['id'])
            ->and($result->platformPostUrl)->toBeString()->not->toBe('');
    }
});

it('passes TikTok privacy and interaction settings to the publishing request', function () {
    $case = ProviderDataset::all()['tiktok'];
    config(['services.social.tiktok' => $case['config']]);
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake([
        'cdn.test/*' => Http::response('video', 200, ['Content-Type' => 'video/mp4']),
        'open.tiktokapis.com/v2/post/publish/creator_info/query/' => Http::response(['data' => ['privacy_level_options' => ['SELF_ONLY']], 'error' => ['code' => 'ok']]),
        'open.tiktokapis.com/v2/post/publish/video/init/' => Http::response([
            'data' => ['publish_id' => 'tiktok-post', 'upload_url' => 'https://upload.tiktok.test/video-1'],
        ]),
        'upload.tiktok.test/video-1' => Http::response([], 200),
    ]);

    (new $case['integration'])->publish(
        publishingChannel(SocialPlatform::TikTok, 'tiktok-user'),
        new PublishPayload('A TikTok video', ['https://cdn.test/video.mp4'], $case['publish_settings']),
        'publish-key',
    );

    Http::assertSent(function (Request $request): bool {
        if (! str_contains($request->url(), '/video/init/')) {
            return false;
        }

        $body = $request->data();

        return ($body['post_info']['privacy_level'] ?? null) === 'SELF_ONLY'
            && ($body['post_info']['disable_comment'] ?? null) === true
            && ($body['post_info']['disable_duet'] ?? null) === true;
    });
});

it('uses the requested Pinterest board and YouTube privacy setting', function () {
    $pinterest = ProviderDataset::all()['pinterest'];
    config(['services.social.pinterest' => $pinterest['config']]);
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['api.pinterest.com/v5/pins' => Http::response(['id' => 'pin-1', 'link' => 'https://pinterest.com/pin/pin-1'])]);
    (new $pinterest['integration'])->publish(publishingChannel(SocialPlatform::Pinterest, 'pin_writer'), new PublishPayload('Pin', ['https://cdn.test/image.jpg'], ['board_id' => 'board-1']), 'publish-key');
    Http::assertSent(fn (Request $request): bool => ($request->data()['board_id'] ?? null) === 'board-1');

    $youtube = ProviderDataset::all()['youtube'];
    config(['services.social.youtube' => $youtube['config']]);
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(function (Request $request) {
        if (str_contains($request->url(), 'upload.youtube.test')) {
            return Http::response(['id' => 'video-1']);
        }

        return Http::response([], 200, ['Location' => 'https://upload.youtube.test/video-1']);
    });
    (new $youtube['integration'])->publish(publishingChannel(SocialPlatform::YouTube, 'channel-1', ChannelKind::Channel), new PublishPayload('Video', ['https://cdn.test/video.mp4'], ['privacy' => 'unlisted']), 'publish-key');
    Http::assertSent(function (Request $request): bool {
        if (! str_contains($request->url(), 'www.googleapis.com/upload/youtube/v3/videos')) {
            return false;
        }

        return ($request->data()['status']['privacyStatus'] ?? null) === 'unlisted';
    });
});

it('uploads Twitter images through the v2 media endpoint', function () {
    $case = ProviderDataset::all()['twitter'];
    config(['services.social.twitter' => $case['config']]);
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake([
        'cdn.test/*' => Http::response('image-bytes', 200, ['Content-Type' => 'image/jpeg']),
        'api.x.com/2/media/upload' => Http::response(['data' => ['id' => 'media-1']]),
        'api.twitter.com/2/tweets' => Http::response(['data' => ['id' => 'tweet-1']]),
    ]);

    (new $case['integration'])->publish(
        publishingChannel(SocialPlatform::Twitter, 'twitter-user'),
        new PublishPayload('A tweet', ['https://cdn.test/image.jpg']),
        'publish-key',
    );

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.x.com/2/media/upload'
        && $request->hasHeader('Authorization', 'Bearer access-token'));
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/2/tweets')
        && ($request->data()['media']['media_ids'] ?? null) === ['media-1']);
});

it('publishes to the Facebook Page channel with its own Page token and no Page lookup', function () {
    $case = ProviderDataset::all()['facebook'];
    config(['services.social.facebook' => $case['config']]);
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['graph.facebook.com/v21.0/page-1/feed' => Http::response(['id' => 'page-1_post-1'])]);

    (new $case['integration'])->publish(
        publishingChannel(SocialPlatform::Facebook, 'page-1', ChannelKind::Page, 'pageone', 'page-access'),
        new PublishPayload('Facebook post'),
        'publish-key',
    );

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/page-1/feed')
        && $request->hasHeader('Authorization', 'Bearer page-access'));
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'access_token=')
        || array_key_exists('access_token', $request->data()));
});

it('reports a rejected Facebook token (Graph error 190) as expired authentication', function () {
    $case = ProviderDataset::all()['facebook'];
    config(['services.social.facebook' => $case['config']]);
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['graph.facebook.com/v21.0/page-1/feed' => Http::response(['error' => ['code' => 190, 'message' => 'Error validating access token']], 400)]);

    expect(fn () => (new $case['integration'])->publish(
        publishingChannel(SocialPlatform::Facebook, 'page-1', ChannelKind::Page),
        new PublishPayload('Facebook post'),
        'publish-key',
    ))->toThrow(AuthenticationExpired::class);
});

it('posts to LinkedIn as the Organization or the member, by channel kind', function (ChannelKind $kind, string $externalId, string $author) {
    $case = ProviderDataset::all()['linkedin'];
    config(['services.social.linkedin' => $case['config']]);
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['api.linkedin.com/rest/posts' => Http::response([], 201, ['x-restli-id' => 'urn:li:share:linkedin-post'])]);

    (new $case['integration'])->publish(publishingChannel(SocialPlatform::LinkedIn, $externalId, $kind), new PublishPayload('A LinkedIn post'), 'publish-key');

    Http::assertSent(fn (Request $request): bool => ($request->data()['author'] ?? null) === $author);
})->with([
    'organization' => [ChannelKind::Organization, '1001', 'urn:li:organization:1001'],
    'profile' => [ChannelKind::Profile, 'linkedin-user', 'urn:li:person:linkedin-user'],
]);

it('sends the configured LinkedIn API version', function () {
    $case = ProviderDataset::all()['linkedin'];
    config(['services.social.linkedin' => [...$case['config'], 'api_version' => '202609']]);
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake([
        'api.linkedin.com/rest/posts' => Http::response([], 201, ['x-restli-id' => 'urn:li:share:linkedin-post']),
    ]);

    (new $case['integration'])->publish(
        publishingChannel(SocialPlatform::LinkedIn, 'linkedin-user'),
        new PublishPayload('A LinkedIn post'),
        'publish-key',
    );

    Http::assertSent(fn (Request $request): bool => $request->hasHeader('LinkedIn-Version', '202609'));
});

it('fails when LinkedIn does not return the created post id header', function () {
    $case = ProviderDataset::all()['linkedin'];
    config(['services.social.linkedin' => $case['config']]);
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake([
        'api.linkedin.com/rest/posts' => Http::response(['headers' => ['x-restli-id' => 'urn:li:share:fake']], 201),
    ]);

    expect(fn () => (new $case['integration'])->publish(
        publishingChannel(SocialPlatform::LinkedIn, 'linkedin-user'),
        new PublishPayload('A LinkedIn post'),
        'publish-key',
    ))->toThrow(InvalidPlatformPayload::class);
});

it('reports nothing published when YouTube does not return a resumable upload location', function () {
    $case = ProviderDataset::all()['youtube'];
    config(['services.social.youtube' => $case['config']]);
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake([
        'cdn.test/*' => Http::response('video', 200, ['Content-Type' => 'video/mp4']),
        'www.googleapis.com/upload/youtube/v3/videos*' => Http::response(['id' => 'video-1'], 200),
    ]);

    expect(fn () => (new $case['integration'])->publish(
        publishingChannel(SocialPlatform::YouTube, 'channel-1'),
        new PublishPayload('Video', ['https://cdn.test/video.mp4'], ['privacy' => 'unlisted']),
        'publish-key',
    ))->toThrow(PublicationNotStarted::class);
});

it('creates one Instagram container per carousel item before the carousel container', function () {
    $case = ProviderDataset::all()['instagram'];
    config(['services.social.instagram' => $case['config']]);
    Sleep::fake();
    Http::swap(new Factory);
    Http::preventStrayRequests();
    $children = 0;
    Http::fake(function (Request $request) use (&$children) {
        if (str_contains($request->url(), '/ig-1/media_publish')) {
            return Http::response(['id' => 'ig-post']);
        }

        if (str_contains($request->url(), '/ig-1/media') && ($request->data()['is_carousel_item'] ?? null) === 'true') {
            $children++;

            return Http::response(['id' => "child-{$children}"]);
        }

        if (str_contains($request->url(), '/ig-1/media')) {
            return Http::response(['id' => 'carousel-1']);
        }

        if (str_contains($request->url(), 'fields=status_code')) {
            return Http::response(['status_code' => 'FINISHED']);
        }

        return Http::response(['permalink' => 'https://instagram.com/p/ig-post']);
    });

    (new $case['integration'])->publish(
        publishingChannel(SocialPlatform::Instagram, 'ig-1'),
        new PublishPayload('Carousel', ['https://cdn.test/one.jpg', 'https://cdn.test/two.jpg']),
        'publish-key',
    );

    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/ig-1/media')
        && ($request->data()['media_type'] ?? null) === 'CAROUSEL'
        && ($request->data()['children'] ?? null) === 'child-1,child-2');
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/ig-1/media_publish')
        && ($request->data()['creation_id'] ?? null) === 'carousel-1');
});

it('waits for an Instagram video container to finish processing before publishing', function () {
    $case = ProviderDataset::all()['instagram'];
    config(['services.social.instagram' => $case['config']]);
    Sleep::fake();
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake([
        'graph.facebook.com/v21.0/ig-1/media_publish' => Http::response(['id' => 'ig-post']),
        'graph.facebook.com/v21.0/ig-1/media' => Http::response(['id' => 'ig-container']),
        'graph.facebook.com/v21.0/ig-container?fields=status_code' => Http::sequence()
            ->push(['status_code' => 'IN_PROGRESS'])
            ->push(['status_code' => 'FINISHED']),
        'graph.facebook.com/v21.0/ig-post*' => Http::response(['permalink' => 'https://instagram.com/p/ig-post']),
    ]);

    (new $case['integration'])->publish(
        publishingChannel(SocialPlatform::Instagram, 'ig-1'),
        new PublishPayload('Reel', ['https://cdn.test/clip.mp4']),
        'publish-key',
    );

    Sleep::assertSleptTimes(1);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/ig-1/media_publish'));
});

it('pins to the chosen Pinterest board and section', function () {
    $pinterest = ProviderDataset::all()['pinterest'];
    config(['services.social.pinterest' => $pinterest['config']]);
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['api.pinterest.com/v5/pins' => Http::response(['id' => 'pin-1'])]);

    (new $pinterest['integration'])->publish(
        publishingChannel(SocialPlatform::Pinterest, 'pin_writer'),
        new PublishPayload('Pin', ['https://cdn.test/image.jpg'], ['board_id' => 'board-1', 'board_section_id' => 'section-1']),
        'publish-key',
    );

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/v5/pins')
        && ($request->data()['board_id'] ?? null) === 'board-1'
        && ($request->data()['board_section_id'] ?? null) === 'section-1');
});

it('refuses a pin without a board, as PUBLISH_REQUEST_INVALID, without looking one up', function () {
    $pinterest = ProviderDataset::all()['pinterest'];
    config(['services.social.pinterest' => $pinterest['config']]);
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake();

    try {
        (new $pinterest['integration'])->publish(publishingChannel(SocialPlatform::Pinterest, 'pin_writer'), new PublishPayload('Pin', ['https://cdn.test/image.jpg'], []), 'publish-key');
        $this->fail('The pin was published without a board.');
    } catch (InvalidPublishRequest $exception) {
        expect($exception->errorCode)->toBe('PUBLISH_REQUEST_INVALID');
    }

    Http::assertNothingSent();
});

/** Fakes Graph for one Instagram account: containers, a finished status, publish and permalink, on the given host. */
function fakeInstagramGraph(string $host = 'graph.facebook.com'): void
{
    config(['services.social.instagram' => ProviderDataset::all()['instagram']['config']]);
    Sleep::fake();
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake([
        "{$host}/v21.0/ig-1/media_publish" => Http::response(['id' => 'ig-post']),
        "{$host}/v21.0/ig-1/media" => Http::response(['id' => 'ig-container']),
        "{$host}/v21.0/ig-container?fields=status_code" => Http::response(['status_code' => 'FINISHED']),
        "{$host}/v21.0/ig-post*" => Http::response(['permalink' => 'https://instagram.com/p/ig-post']),
    ]);
}

/** @return array<string, mixed> the fields of the one container created */
function instagramContainerFields(): array
{
    $created = Http::recorded(fn (Request $request): bool => str_ends_with($request->url(), '/ig-1/media'));

    expect($created)->toHaveCount(1);

    return $created[0][0]->data();
}

it('publishes an Instagram post type the way it was chosen', function (string $postType, string $media, array $expected, array $absent) {
    fakeInstagramGraph();

    (new InstagramIntegration)->publish(
        publishingChannel(SocialPlatform::Instagram, 'ig-1', ChannelKind::BusinessAccount),
        new PublishPayload('Caption', [$media], $postType === '' ? [] : ['post_type' => $postType]),
        'publish-key',
    );

    expect(instagramContainerFields())->toMatchArray($expected)->not->toHaveKeys($absent);
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/ig-1/media_publish'));
})->with([
    'reel' => ['reel', 'https://cdn.test/clip.mp4', ['media_type' => 'REELS', 'video_url' => 'https://cdn.test/clip.mp4', 'caption' => 'Caption'], []],
    'image story' => ['story', 'https://cdn.test/photo.jpg', ['media_type' => 'STORIES', 'image_url' => 'https://cdn.test/photo.jpg'], ['caption']],
    'video story' => ['story', 'https://cdn.test/clip.mp4', ['media_type' => 'STORIES', 'video_url' => 'https://cdn.test/clip.mp4'], ['caption']],
    'post image' => ['post', 'https://cdn.test/photo.jpg', ['image_url' => 'https://cdn.test/photo.jpg', 'caption' => 'Caption'], ['media_type']],
    'post video' => ['post', 'https://cdn.test/clip.mp4', ['media_type' => 'REELS', 'video_url' => 'https://cdn.test/clip.mp4', 'caption' => 'Caption'], []],
    'no type' => ['', 'https://cdn.test/photo.jpg', ['image_url' => 'https://cdn.test/photo.jpg', 'caption' => 'Caption'], ['media_type']],
]);

it('refuses Instagram media that does not fit the post type, before calling Instagram', function (string $postType, array $media) {
    fakeInstagramGraph();

    expect(fn () => (new InstagramIntegration)->publish(
        publishingChannel(SocialPlatform::Instagram, 'ig-1', ChannelKind::BusinessAccount),
        new PublishPayload('Caption', $media, ['post_type' => $postType]),
        'publish-key',
    ))->toThrow(InvalidPublishRequest::class);

    Http::assertNothingSent();
})->with([
    'reel with an image' => ['reel', ['https://cdn.test/photo.jpg']],
    'reel with two videos' => ['reel', ['https://cdn.test/one.mp4', 'https://cdn.test/two.mp4']],
    'story with two images' => ['story', ['https://cdn.test/one.jpg', 'https://cdn.test/two.jpg']],
]);

it('publishes to an Instagram Login channel through graph.instagram.com with the login token', function () {
    fakeInstagramGraph('graph.instagram.com');

    (new InstagramIntegration)->publish(
        publishingChannel(SocialPlatform::Instagram, 'ig-1', ChannelKind::BusinessAccount, token: 'ig-login-token', route: ConnectionProvider::InstagramLogin),
        new PublishPayload('Caption', ['https://cdn.test/photo.jpg']),
        'publish-key',
    );

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://graph.instagram.com/v21.0/ig-1/media'
        && $request->hasHeader('Authorization', 'Bearer ig-login-token'));
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://graph.instagram.com/v21.0/ig-1/media_publish');
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'graph.facebook.com'));
});

it('gives Instagram longer than a normal call to download the media while it creates a container', function () {
    fakeInstagramGraph();
    $timeouts = [];
    Http::fake([
        'graph.facebook.com/v21.0/ig-1/media' => function (Request $request, array $options) use (&$timeouts) {
            $timeouts[] = $options['timeout'];

            return Http::response(['id' => 'ig-container']);
        },
    ]);

    (new InstagramIntegration)->publish(
        publishingChannel(SocialPlatform::Instagram, 'ig-1', ChannelKind::BusinessAccount),
        new PublishPayload('Caption', ['https://cdn.test/photo.jpg']),
        'publish-key',
    );

    expect($timeouts)->toBe([60]);
});

/** @param  array<string, mixed>|null  $permalink  what Threads answers for the post's permalink; null makes the lookup fail */
function fakeThreadsGraph(?array $permalink): void
{
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake([
        'graph.threads.net/v1.0/th-1/threads_publish*' => Http::response(['id' => '18073387622503187']),
        'graph.threads.net/v1.0/th-1/threads*' => Http::response(['id' => 'th-container']),
        'graph.threads.net/v1.0/18073387622503187*' => $permalink === null ? Http::response(['error' => ['message' => 'Unavailable']], 500) : Http::response($permalink),
    ]);
}

it('links a Threads post by the permalink Threads gives it, not its numeric id', function () {
    fakeThreadsGraph(['permalink' => 'https://www.threads.com/@paytosocial/post/DenE8zDjlSB', 'id' => '18073387622503187']);

    $result = (new ThreadsIntegration)->publish(publishingChannel(SocialPlatform::Threads, 'th-1', handle: 'paytosocial'), new PublishPayload('Hello'), 'publish-key');

    expect($result->platformPostId)->toBe('18073387622503187')
        ->and($result->platformPostUrl)->toBe('https://www.threads.com/@paytosocial/post/DenE8zDjlSB');
    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://graph.threads.net/v1.0/18073387622503187?fields=permalink'));
});

it('links the Threads profile when the permalink cannot be read, instead of a broken post link', function () {
    fakeThreadsGraph(null);

    $result = (new ThreadsIntegration)->publish(publishingChannel(SocialPlatform::Threads, 'th-1', handle: 'paytosocial'), new PublishPayload('Hello'), 'publish-key');

    expect($result->platformPostId)->toBe('18073387622503187')
        ->and($result->platformPostUrl)->toBe('https://www.threads.com/@paytosocial');
});

function publishingChannel(
    SocialPlatform $platform,
    string $externalId,
    ChannelKind $kind = ChannelKind::Profile,
    ?string $handle = 'writer',
    string $token = 'access-token',
    ?ConnectionProvider $route = null,
): PublishingChannel {
    return new PublishingChannel('channel-id', $platform, $kind, $externalId, 'Writer', $handle, $token, false, $route);
}
