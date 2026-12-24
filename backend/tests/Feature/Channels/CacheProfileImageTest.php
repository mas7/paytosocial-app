<?php

use App\Modules\SocialAccounts\Actions\CacheProfileImage;
use App\Modules\Webhooks\Contracts\ResolvesHostnames;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    config(['paytosocial.media_disk' => 'public']);
    $this->instance(ResolvesHostnames::class, new class implements ResolvesHostnames
    {
        public function resolve(string $host): array
        {
            return ['157.240.1.1'];
        }
    });
});

it('stores a real profile image and keeps its stable URL when the provider link expires', function () {
    $bytes = UploadedFile::fake()->image('avatar.png')->get();
    Http::fake(['https://scontent.fbcdn.net/*' => Http::sequence()->push($bytes, 200)->push('URL signature expired', 403)]);
    $cache = app(CacheProfileImage::class);
    $url = $cache->execute('workspace-a', 'facebook:page-1', 'https://scontent.fbcdn.net/avatar.png?sig=old');

    expect($url)->toStartWith(Storage::disk('public')->url('avatars/workspace-a/'));
    expect(Storage::disk('public')->get(Storage::disk('public')->allFiles()[0]))->toBe($bytes);
    expect($cache->execute('workspace-a', 'facebook:page-1', 'https://scontent.fbcdn.net/avatar.png?sig=expired'))->toBe($url);
});

it('does not store redirects, oversized bodies, SVG or non-image responses', function (int $status, string $body) {
    Http::fake(['*' => Http::response($body, $status, ['Location' => 'http://127.0.0.1/secret'])]);
    app(CacheProfileImage::class)->execute('workspace-a', 'facebook:page-1', 'https://scontent.fbcdn.net/a');
    expect(Storage::disk('public')->allFiles())->toBe([]);
})->with([[302, ''], [200, '<svg onload="alert(1)"></svg>'], [200, 'not an image'], [200, str_repeat('a', 2097153)]]);

it('never downloads unapproved hosts or URLs with credentials', function (string $url) {
    Http::fake();
    app(CacheProfileImage::class)->execute('workspace-a', 'facebook:page-1', $url);
    Http::assertNothingSent();
})->with(['http://scontent.fbcdn.net/a', 'https://localhost/a', 'https://fbcdn.net.attacker.test/a', 'https://user:pass@scontent.fbcdn.net/a']);

it('refuses private DNS addresses even for an allowed CDN hostname', function () {
    $this->instance(ResolvesHostnames::class, new class implements ResolvesHostnames
    {
        public function resolve(string $host): array
        {
            return ['127.0.0.1'];
        }
    });
    Http::fake();
    app(CacheProfileImage::class)->execute('workspace-a', 'facebook:page-1', 'https://scontent.fbcdn.net/a');
    Http::assertNothingSent();
});

it('isolates cached photos by workspace and refreshes their contents', function () {
    $first = UploadedFile::fake()->image('a.png', 2, 2)->get();
    $second = UploadedFile::fake()->image('b.png', 4, 4)->get();
    Http::fake(['*' => Http::sequence()->push($first)->push($first)->push($second)]);
    $cache = app(CacheProfileImage::class);
    $a = $cache->execute('workspace-a', 'facebook:page-1', 'https://scontent.fbcdn.net/a');
    $b = $cache->execute('workspace-b', 'facebook:page-1', 'https://scontent.fbcdn.net/a');
    expect($a)->not->toBe($b);
    expect($cache->execute('workspace-a', 'facebook:page-1', 'https://scontent.fbcdn.net/b'))->toBe($a);
    expect(Storage::disk('public')->get(Storage::disk('public')->allFiles('avatars/workspace-a')[0]))->toBe($second);
});

it('can serve dashboard photos locally while publishing media uses a public origin', function () {
    config(['paytosocial.profile_image_url' => 'http://localhost:8000/storage']);
    Http::fake(['*' => Http::response(UploadedFile::fake()->image('photo.png')->get())]);
    $url = app(CacheProfileImage::class)->execute('workspace-a', 'facebook:page-1', 'https://scontent.fbcdn.net/a');
    expect($url)->toStartWith('http://localhost:8000/storage/avatars/workspace-a/');
});
