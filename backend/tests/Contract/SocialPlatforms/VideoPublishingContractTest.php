<?php

use App\Modules\Publishing\Data\PublishPayload;
use App\Modules\SocialAccounts\Data\PublishingChannel;
use App\Modules\SocialAccounts\Enums\ChannelKind;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Exceptions\InvalidPublishRequest;
use App\Modules\SocialAccounts\Exceptions\PermanentPlatformFailure;
use App\Modules\SocialAccounts\Exceptions\PublicationNotStarted;
use App\Modules\SocialAccounts\Exceptions\TemporaryPlatformFailure;
use App\Modules\SocialAccounts\Integrations\Facebook\FacebookIntegration;
use App\Modules\SocialAccounts\Integrations\Instagram\InstagramIntegration;
use App\Modules\SocialAccounts\Integrations\Pinterest\PinterestIntegration;
use App\Modules\SocialAccounts\Integrations\Threads\ThreadsIntegration;
use App\Modules\SocialAccounts\Integrations\TikTok\TikTokIntegration;
use App\Modules\SocialAccounts\Integrations\Twitter\TwitterIntegration;
use App\Modules\SocialAccounts\Integrations\YouTube\YouTubeIntegration;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\Support\Mp4;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Sleep::fake();
});

function videoChannel(SocialPlatform $platform, string $externalId = 'remote-1'): PublishingChannel
{
    return new PublishingChannel('channel-id', $platform, ChannelKind::Profile, $externalId, 'Writer', 'writer', 'access-token');
}

/** @param array<string, mixed> $overrides */
function creatorInfo(array $overrides = []): array
{
    return [
        'data' => array_merge([
            'creator_username' => 'writer',
            'privacy_level_options' => ['PUBLIC_TO_EVERYONE', 'SELF_ONLY'],
            'comment_disabled' => false,
            'duet_disabled' => false,
            'stitch_disabled' => false,
            'max_video_post_duration_sec' => 600,
        ], $overrides),
        'error' => ['code' => 'ok', 'message' => '', 'log_id' => 'log-1'],
    ];
}

/** @param array<string, mixed> $fakes */
function fakeTikTok(array $fakes = [], string $video = '0123456789abcdefghijk'): void
{
    Http::fake([
        'cdn.test/clip.mp4' => Http::response($video, 200, ['Content-Type' => 'video/mp4']),
        'cdn.test/photo.jpg' => Http::response('jpeg', 200, ['Content-Type' => 'image/jpeg']),
        'open.tiktokapis.com/v2/post/publish/creator_info/query/' => Http::response(creatorInfo()),
        'open.tiktokapis.com/v2/post/publish/video/init/' => Http::response([
            'data' => ['publish_id' => 'publish-1', 'upload_url' => 'https://upload.tiktok.test/video-1'],
            'error' => ['code' => 'ok'],
        ]),
        'upload.tiktok.test/video-1' => Http::sequence()->push('', 206)->push('', 201),
        ...$fakes,
    ]);
}

it('uploads a TikTok video in chunks and waits for TikTok to confirm it', function () {
    fakeTikTok();

    $result = (new TikTokIntegration(chunkSize: 10))->publish(
        videoChannel(SocialPlatform::TikTok),
        new PublishPayload('A TikTok video', ['https://cdn.test/clip.mp4'], ['privacy_level' => 'SELF_ONLY']),
        'target-1:1',
    );

    expect($result->isProcessing())->toBeTrue()
        ->and($result->providerReference)->toBe('publish-1');
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/video/init/')
        && $request->data()['source_info'] === ['source' => 'FILE_UPLOAD', 'video_size' => 21, 'chunk_size' => 10, 'total_chunk_count' => 2]);
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://upload.tiktok.test/video-1'
        && $request->hasHeader('Content-Range', 'bytes 0-9/21')
        && $request->body() === '0123456789');
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://upload.tiktok.test/video-1'
        && $request->hasHeader('Content-Range', 'bytes 10-20/21')
        && $request->body() === 'abcdefghijk');
});

it('uploads a small TikTok video in one chunk', function () {
    fakeTikTok(['upload.tiktok.test/video-1' => Http::response('', 201)], video: 'tiny');

    (new TikTokIntegration(chunkSize: 10))->publish(
        videoChannel(SocialPlatform::TikTok),
        new PublishPayload('A TikTok video', ['https://cdn.test/clip.mp4'], ['privacy_level' => 'SELF_ONLY']),
        'target-1:1',
    );

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/video/init/')
        && $request->data()['source_info'] === ['source' => 'FILE_UPLOAD', 'video_size' => 4, 'chunk_size' => 4, 'total_chunk_count' => 1]);
});

it('keeps TikTok interactions off when the creator has disabled them', function () {
    fakeTikTok(['open.tiktokapis.com/v2/post/publish/creator_info/query/' => Http::response(creatorInfo(['comment_disabled' => true, 'duet_disabled' => true]))]);

    (new TikTokIntegration(chunkSize: 10))->publish(
        videoChannel(SocialPlatform::TikTok),
        new PublishPayload('A TikTok video', ['https://cdn.test/clip.mp4'], ['privacy_level' => 'SELF_ONLY', 'disable_comment' => false]),
        'target-1:1',
    );

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/video/init/')
        && $request->data()['post_info']['disable_comment'] === true
        && $request->data()['post_info']['disable_duet'] === true
        && $request->data()['post_info']['disable_stitch'] === false);
});

it('refuses a TikTok post before uploading when the creator cannot use it', function (array $creator, array $settings, array $media, string $exception) {
    fakeTikTok(['open.tiktokapis.com/v2/post/publish/creator_info/query/' => Http::response($creator)]);

    expect(fn () => (new TikTokIntegration)->publish(
        videoChannel(SocialPlatform::TikTok),
        new PublishPayload('A TikTok video', $media, $settings),
        'target-1:1',
    ))->toThrow($exception);

    Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/video/init/'));
})->with([
    'privacy not allowed' => [fn () => creatorInfo(['privacy_level_options' => ['SELF_ONLY']]), ['privacy_level' => 'PUBLIC_TO_EVERYONE'], ['https://cdn.test/clip.mp4'], InvalidPublishRequest::class],
    'posting limit reached' => [fn () => [...creatorInfo(), 'error' => ['code' => 'spam_risk_too_many_posts', 'message' => 'Too many posts']], ['privacy_level' => 'SELF_ONLY'], ['https://cdn.test/clip.mp4'], PermanentPlatformFailure::class],
    'no video' => [fn () => creatorInfo(), ['privacy_level' => 'SELF_ONLY'], [], InvalidPublishRequest::class],
    'not a video' => [fn () => creatorInfo(), ['privacy_level' => 'SELF_ONLY'], ['https://cdn.test/photo.jpg'], InvalidPublishRequest::class],
    'no privacy level' => [fn () => creatorInfo(), [], ['https://cdn.test/clip.mp4'], InvalidPublishRequest::class],
]);

it('refuses a TikTok video longer than the creator may post before uploading it', function () {
    fakeTikTok(video: Mp4::withDuration(1000, 601000));

    expect(fn () => (new TikTokIntegration)->publish(
        videoChannel(SocialPlatform::TikTok),
        new PublishPayload('A long video', ['https://cdn.test/clip.mp4'], ['privacy_level' => 'SELF_ONLY']),
        'target-1:1',
    ))->toThrow(InvalidPublishRequest::class, 'up to 600 seconds');

    Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/video/init/'));
});

it('confirms a TikTok post from its publish status', function () {
    Http::fake(['open.tiktokapis.com/v2/post/publish/status/fetch/' => Http::sequence()
        ->push(['data' => ['status' => 'PROCESSING_UPLOAD'], 'error' => ['code' => 'ok']])
        ->push(['data' => ['status' => 'PUBLISH_COMPLETE', 'publicaly_available_post_id' => [7300000000000000001]], 'error' => ['code' => 'ok']]),
    ]);
    $tiktok = new TikTokIntegration;

    $pending = $tiktok->confirm(videoChannel(SocialPlatform::TikTok), 'publish-1');
    $published = $tiktok->confirm(videoChannel(SocialPlatform::TikTok), 'publish-1');

    expect($pending->isProcessing())->toBeTrue()
        ->and($published->platformPostId)->toBe('7300000000000000001')
        ->and($published->platformPostUrl)->toBe('https://www.tiktok.com/@writer/video/7300000000000000001');
    Http::assertSent(fn (Request $request): bool => $request->data() === ['publish_id' => 'publish-1']
        && $request->hasHeader('Authorization', 'Bearer access-token'));
});

it('confirms a private TikTok post that has no public id', function () {
    Http::fake(['open.tiktokapis.com/v2/post/publish/status/fetch/' => Http::response(['data' => ['status' => 'PUBLISH_COMPLETE'], 'error' => ['code' => 'ok']])]);

    $result = (new TikTokIntegration)->confirm(videoChannel(SocialPlatform::TikTok), 'publish-1');

    expect($result->platformPostId)->toBe('publish-1')
        ->and($result->platformPostUrl)->toBe('https://www.tiktok.com/@writer');
});

it('reports a TikTok post that failed after upload', function () {
    Http::fake(['open.tiktokapis.com/v2/post/publish/status/fetch/' => Http::response(['data' => ['status' => 'FAILED', 'fail_reason' => 'duration_check_failed'], 'error' => ['code' => 'ok']])]);

    expect(fn () => (new TikTokIntegration)->confirm(videoChannel(SocialPlatform::TikTok), 'publish-1'))
        ->toThrow(PermanentPlatformFailure::class, 'duration_check_failed');
});

/** @param array<string, mixed> $fakes */
function fakeTwitterVideo(array $fakes = []): void
{
    Http::fake([
        'cdn.test/clip.mp4' => Http::response('0123456789', 200, ['Content-Type' => 'video/mp4']),
        'cdn.test/photo.jpg' => Http::response('jpeg', 200, ['Content-Type' => 'image/jpeg']),
        'cdn.test/file.pdf' => Http::response('pdf', 200, ['Content-Type' => 'application/pdf']),
        'api.x.com/2/media/upload/initialize' => Http::response(['data' => ['id' => 'media-9', 'media_key' => '7_media-9', 'expires_after_secs' => 86400]]),
        'api.x.com/2/media/upload/media-9/append' => Http::response(['data' => ['expires_at' => 1893456000]]),
        'api.x.com/2/media/upload/media-9/finalize' => Http::response(['data' => ['id' => 'media-9', 'processing_info' => ['state' => 'pending', 'check_after_secs' => 2]]]),
        'api.x.com/2/media/upload?*' => Http::response(['data' => ['id' => 'media-9', 'processing_info' => ['state' => 'succeeded', 'progress_percent' => 100]]]),
        'api.twitter.com/2/tweets' => Http::response(['data' => ['id' => 'tweet-1']]),
        ...$fakes,
    ]);
}

it('uploads a Twitter video in segments and waits for processing before tweeting', function () {
    fakeTwitterVideo();

    $result = (new TwitterIntegration(segmentSize: 4))->publish(
        videoChannel(SocialPlatform::Twitter),
        new PublishPayload('A video tweet', ['https://cdn.test/clip.mp4']),
        'target-1:1',
    );

    expect($result->platformPostId)->toBe('tweet-1');
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/media/upload/initialize')
        && $request->data() === ['media_type' => 'video/mp4', 'total_bytes' => 10, 'media_category' => 'tweet_video']);
    Http::assertSentCount(8);
    foreach ([0 => '0123', 1 => '4567', 2 => '89'] as $index => $segment) {
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/media-9/append')
            && collect($request->data())->contains(fn (array $part): bool => $part['name'] === 'segment_index' && (string) $part['contents'] === (string) $index)
            && collect($request->data())->contains(fn (array $part): bool => $part['name'] === 'media' && $part['contents'] === $segment));
    }
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'media_id=media-9'));
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/2/tweets')
        && $request->data()['media']['media_ids'] === ['media-9']);
    Sleep::assertSleptTimes(1);
});

it('does not tweet when Twitter fails to process the video', function () {
    fakeTwitterVideo(['api.x.com/2/media/upload?*' => Http::response(['data' => ['id' => 'media-9', 'processing_info' => ['state' => 'failed']]])]);

    expect(fn () => (new TwitterIntegration(segmentSize: 4))->publish(
        videoChannel(SocialPlatform::Twitter),
        new PublishPayload('A video tweet', ['https://cdn.test/clip.mp4']),
        'target-1:1',
    ))->toThrow(PermanentPlatformFailure::class);

    Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/2/tweets'));
});

it('refuses Twitter media it cannot post', function (array $media) {
    fakeTwitterVideo();

    expect(fn () => (new TwitterIntegration)->publish(
        videoChannel(SocialPlatform::Twitter),
        new PublishPayload('A tweet', $media),
        'target-1:1',
    ))->toThrow(InvalidPublishRequest::class);

    Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/2/tweets'));
})->with([
    'unsupported file' => [['https://cdn.test/file.pdf']],
    'video with images' => [['https://cdn.test/clip.mp4', 'https://cdn.test/photo.jpg']],
]);

/** @param array<string, mixed> $fakes */
function fakeYouTube(array $fakes = []): void
{
    Http::fake([
        'cdn.test/clip.mp4' => Http::response('0123456789', 200, ['Content-Type' => 'video/mp4']),
        'www.googleapis.com/upload/youtube/v3/videos*' => Http::response([], 200, ['Location' => 'https://upload.youtube.test/session-1']),
        'upload.youtube.test/session-1' => Http::sequence()
            ->push('', 308, ['Range' => 'bytes=0-3'])
            ->push('', 308, ['Range' => 'bytes=0-7'])
            ->push(['id' => 'video-1'], 201),
        ...$fakes,
    ]);
}

it('uploads a YouTube video in resumable chunks', function () {
    fakeYouTube();

    $result = (new YouTubeIntegration(chunkSize: 4))->publish(
        videoChannel(SocialPlatform::YouTube),
        new PublishPayload('A video', ['https://cdn.test/clip.mp4'], ['privacy' => 'unlisted']),
        'target-1:1',
    );

    expect($result->platformPostId)->toBe('video-1');
    Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'uploadType=resumable')
        && $request->hasHeader('X-Upload-Content-Length', '10')
        && $request->hasHeader('X-Upload-Content-Type', 'video/mp4'));
    foreach (['bytes 0-3/10' => '0123', 'bytes 4-7/10' => '4567', 'bytes 8-9/10' => '89'] as $range => $chunk) {
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://upload.youtube.test/session-1'
            && $request->hasHeader('Content-Range', $range)
            && $request->body() === $chunk);
    }
});

it('fails when YouTube has not received the whole video after the last chunk', function () {
    fakeYouTube(['upload.youtube.test/session-1' => Http::response('', 308, ['Range' => 'bytes=0-3'])]);

    expect(fn () => (new YouTubeIntegration(chunkSize: 4))->publish(
        videoChannel(SocialPlatform::YouTube),
        new PublishPayload('A video', ['https://cdn.test/clip.mp4'], ['privacy' => 'unlisted']),
        'target-1:1',
    ))->toThrow(PermanentPlatformFailure::class);
});

it('refuses posts a platform cannot take before calling it', function (string $integration, SocialPlatform $platform, array $media, array $settings) {
    Http::fake(['cdn.test/*' => Http::response('bytes', 200, ['Content-Type' => 'video/mp4'])]);

    expect(fn () => (new $integration)->publish(videoChannel($platform), new PublishPayload('A post', $media, $settings), 'target-1:1'))
        ->toThrow(InvalidPublishRequest::class);

    Http::assertNotSent(fn (Request $request): bool => ! str_starts_with($request->url(), 'https://cdn.test/'));
})->with([
    'youtube without video' => [YouTubeIntegration::class, SocialPlatform::YouTube, [], ['privacy' => 'public']],
    'youtube unknown privacy' => [YouTubeIntegration::class, SocialPlatform::YouTube, ['https://cdn.test/clip.mp4'], ['privacy' => 'friends']],
    'instagram without media' => [InstagramIntegration::class, SocialPlatform::Instagram, [], []],
    'pinterest without image' => [PinterestIntegration::class, SocialPlatform::Pinterest, [], ['board_id' => 'board-1']],
]);

it('refuses a pin without a chosen board instead of picking one', function () {
    Http::fake([
        'cdn.test/*' => Http::response('bytes', 200, ['Content-Type' => 'image/jpeg']),
        'api.pinterest.com/*' => Http::response(['items' => [['id' => 'board-7', 'name' => 'Ideas']]]),
    ]);

    expect(fn () => (new PinterestIntegration)->publish(videoChannel(SocialPlatform::Pinterest), new PublishPayload('Pin', ['https://cdn.test/photo.jpg']), 'target-1:1'))
        ->toThrow(InvalidPublishRequest::class, 'Choose a Pinterest board for this pin.');
    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'api.pinterest.com'));
});

/**
 * Only the step that makes the post live can leave its outcome unknown. A
 * temporary error or unreadable reply before it means nothing was published.
 */
it('reports a temporary error before the post goes live as nothing published', function (array $case, string $exception) {
    [$publish, $fakes] = $case;

    expect(fn () => $publish($fakes))->toThrow($exception);
})->with([
    'tiktok creator info' => [fn () => ['tiktokPublish', ['open.tiktokapis.com/v2/post/publish/creator_info/query/' => Http::response([], 503)]], PublicationNotStarted::class],
    'tiktok init' => [fn () => ['tiktokPublish', ['open.tiktokapis.com/v2/post/publish/video/init/' => Http::response([], 503)]], PublicationNotStarted::class],
    'tiktok first chunk' => [fn () => ['tiktokPublish', ['upload.tiktok.test/video-1' => Http::response('', 503)]], PublicationNotStarted::class],
    'tiktok last chunk' => [fn () => ['tiktokPublish', ['upload.tiktok.test/video-1' => Http::sequence()->push('', 206)->push('', 503)]], TemporaryPlatformFailure::class],
    'twitter video segment' => [fn () => ['twitterPublish', ['api.x.com/2/media/upload/media-9/append' => Http::response([], 503)]], PublicationNotStarted::class],
    'twitter tweet' => [fn () => ['twitterPublish', ['api.twitter.com/2/tweets' => Http::response([], 503)]], TemporaryPlatformFailure::class],
    'youtube session' => [fn () => ['youtubePublish', ['www.googleapis.com/upload/youtube/v3/videos*' => Http::response([], 503)]], PublicationNotStarted::class],
    'youtube first chunk' => [fn () => ['youtubePublish', ['upload.youtube.test/session-1' => Http::response('', 503)]], PublicationNotStarted::class],
    'youtube last chunk' => [fn () => ['youtubePublish', ['upload.youtube.test/session-1' => Http::sequence()->push('', 308)->push('', 308)->push('', 503)]], TemporaryPlatformFailure::class],
    'instagram container' => [fn () => ['instagramPublish', ['graph.facebook.com/v21.0/remote-1/media' => Http::response([], 503)]], PublicationNotStarted::class],
    'instagram processing error' => [fn () => ['instagramPublish', ['graph.facebook.com/v21.0/container-1?fields=status_code' => Http::response(['status_code' => 'ERROR'])]], PublicationNotStarted::class],
    'instagram publish' => [fn () => ['instagramPublish', ['graph.facebook.com/v21.0/remote-1/media_publish' => Http::response([], 503)]], TemporaryPlatformFailure::class],
    'threads container' => [fn () => ['threadsPublish', ['graph.threads.net/v1.0/remote-1/threads' => Http::response([], 503)]], PublicationNotStarted::class],
    'threads publish' => [fn () => ['threadsPublish', ['graph.threads.net/v1.0/remote-1/threads_publish' => Http::response([], 503)]], TemporaryPlatformFailure::class],
    'facebook post' => [fn () => ['facebookPublish', ['graph.facebook.com/v21.0/page-1/feed' => Http::response([], 503)]], TemporaryPlatformFailure::class],
]);

/** @param array<string, mixed> $fakes */
function tiktokPublish(array $fakes): void
{
    fakeTikTok($fakes);

    (new TikTokIntegration(chunkSize: 10))->publish(videoChannel(SocialPlatform::TikTok), new PublishPayload('Video', ['https://cdn.test/clip.mp4'], ['privacy_level' => 'SELF_ONLY']), 'target-1:1');
}

/** @param array<string, mixed> $fakes */
function twitterPublish(array $fakes): void
{
    fakeTwitterVideo($fakes);

    (new TwitterIntegration(segmentSize: 4))->publish(videoChannel(SocialPlatform::Twitter), new PublishPayload('Video', ['https://cdn.test/clip.mp4']), 'target-1:1');
}

/** @param array<string, mixed> $fakes */
function youtubePublish(array $fakes): void
{
    fakeYouTube($fakes);

    (new YouTubeIntegration(chunkSize: 4))->publish(videoChannel(SocialPlatform::YouTube), new PublishPayload('Video', ['https://cdn.test/clip.mp4'], ['privacy' => 'unlisted']), 'target-1:1');
}

/** @param array<string, mixed> $fakes */
function instagramPublish(array $fakes): void
{
    Http::fake([
        'graph.facebook.com/v21.0/remote-1/media' => Http::response(['id' => 'container-1']),
        'graph.facebook.com/v21.0/container-1?fields=status_code' => Http::response(['status_code' => 'FINISHED']),
        'graph.facebook.com/v21.0/remote-1/media_publish' => Http::response(['id' => 'ig-post']),
        'graph.facebook.com/v21.0/ig-post*' => Http::response(['permalink' => 'https://instagram.com/p/ig-post']),
        ...$fakes,
    ]);

    (new InstagramIntegration)->publish(videoChannel(SocialPlatform::Instagram), new PublishPayload('Photo', ['https://cdn.test/photo.jpg']), 'target-1:1');
}

/** @param array<string, mixed> $fakes */
function threadsPublish(array $fakes): void
{
    Http::fake([
        'graph.threads.net/v1.0/remote-1/threads' => Http::response(['id' => 'container-1']),
        'graph.threads.net/v1.0/remote-1/threads_publish' => Http::response(['id' => 'thread-1']),
        ...$fakes,
    ]);

    (new ThreadsIntegration)->publish(videoChannel(SocialPlatform::Threads), new PublishPayload('A thread'), 'target-1:1');
}

/** @param array<string, mixed> $fakes */
function facebookPublish(array $fakes): void
{
    Http::fake([
        'graph.facebook.com/v21.0/page-1/feed' => Http::response(['id' => 'page-1_post-1']),
        ...$fakes,
    ]);

    (new FacebookIntegration)->publish(videoChannel(SocialPlatform::Facebook, 'page-1'), new PublishPayload('A post'), 'target-1:1');
}
