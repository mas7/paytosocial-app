<?php

use App\Modules\SocialAccounts\Exceptions\MediaUnavailable;
use App\Modules\SocialAccounts\Integrations\Support\TemporaryMedia;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Mp4;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    Http::swap(new Factory);
    Http::preventStrayRequests();
});

it('reads our own uploaded media from storage without making a public HTTP round trip', function () {
    Storage::fake('public');
    $path = 'media/workspace-a/clip.mp4';
    Storage::disk('public')->put($path, 'video-bytes');
    Http::fake();

    $bytes = TemporaryMedia::download(Storage::disk('public')->url($path), fn (TemporaryMedia $media): string => $media->read(0, $media->size));

    expect($bytes)->toBe('video-bytes');
    Http::assertNothingSent();
});

it('refuses traversal and missing files in our own storage without falling back to HTTP', function (string $path) {
    Storage::fake('public');
    Http::fake();
    expect(fn () => TemporaryMedia::download(Storage::disk('public')->url($path), fn (): bool => true))->toThrow(MediaUnavailable::class);
    Http::assertNothingSent();
})->with(['media/workspace-a/missing.mp4', 'media/workspace-a/../secret', 'media/workspace-a/%2e%2e%2fsecret']);

it('downloads media to a temporary file and reads it in chunks', function () {
    Http::fake(['cdn.test/clip.mp4' => Http::response('0123456789', 200, ['Content-Type' => 'video/mp4'])]);

    $seen = TemporaryMedia::download('https://cdn.test/clip.mp4', function (TemporaryMedia $media): array {
        return [
            'path' => $media->path,
            'size' => $media->size,
            'type' => $media->contentType,
            'chunks' => iterator_to_array($media->chunks(4), false),
            'middle' => $media->read(3, 5),
        ];
    });

    expect($seen['size'])->toBe(10)
        ->and($seen['type'])->toBe('video/mp4')
        ->and($seen['chunks'])->toBe(['0123', '4567', '89'])
        ->and($seen['middle'])->toBe('34567')
        ->and(file_exists($seen['path']))->toBeFalse();
});

it('deletes the temporary file when the callback fails', function () {
    Http::fake(['cdn.test/clip.mp4' => Http::response('video', 200, ['Content-Type' => 'video/mp4'])]);
    $path = null;

    expect(fn () => TemporaryMedia::download('https://cdn.test/clip.mp4', function (TemporaryMedia $media) use (&$path): never {
        $path = $media->path;

        throw new RuntimeException('provider failed');
    }))->toThrow(RuntimeException::class);

    expect(file_exists($path))->toBeFalse();
});

it('reports media that cannot be downloaded', function (Closure $response) {
    Http::fake(['cdn.test/*' => $response]);

    expect(fn () => TemporaryMedia::download('https://cdn.test/clip.mp4', fn (): bool => true))
        ->toThrow(MediaUnavailable::class);
})->with([
    'missing file' => [fn () => Http::response('', 404)],
    'empty file' => [fn () => Http::response('', 200)],
    'storage error' => [fn () => Http::response('', 503)],
    'connection failure' => [fn () => fn () => throw new ConnectionException('timed out')],
]);

it('reads the duration of an MP4 or MOV video from its movie header', function (string $video, ?float $seconds) {
    Http::fake(['cdn.test/clip.mp4' => Http::response($video, 200, ['Content-Type' => 'video/mp4'])]);

    $duration = TemporaryMedia::download('https://cdn.test/clip.mp4', fn (TemporaryMedia $media): ?float => $media->durationInSeconds());

    expect($duration)->toBe($seconds);
})->with([
    'header first' => [fn () => Mp4::withDuration(1000, 90500), 90.5],
    'header after the media data' => [fn () => Mp4::withDuration(600, 36000, moovAtEnd: true), 60.0],
    'version 1 header' => [fn () => Mp4::withDuration(90000, 5400000, version: 1), 60.0],
    'not an MP4' => ['webm-or-garbage-bytes', null],
]);
