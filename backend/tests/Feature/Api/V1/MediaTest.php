<?php

use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Media\Http\Requests\UploadMediaRequest;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

function mediaApiKey(array $scopes = ['media:write']): array
{
    $rawKey = 'ptsl_live_10101010101010101010';
    $apiKey = WorkspaceApiKey::factory()->create(['key_hash' => hash('sha256', $rawKey), 'scopes' => $scopes]);

    return [$rawKey, $apiKey];
}

it('stores inspected media below the authenticated workspace and returns the legacy dto', function () {
    Storage::fake('public');
    [$rawKey, $apiKey] = mediaApiKey();
    $file = UploadedFile::fake()->image('../avatar.png', 20, 20)->size(10);

    $response = $this->withToken($rawKey)->post('/api/v1/media', ['files' => [$file]], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('success', true)->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.files.0.filename', 'avatar.png')
        ->assertJsonPath('data.files.0.type', 'image/png');

    $storedFiles = Storage::disk('public')->allFiles("media/{$apiKey->workspace_id}");
    $path = parse_url((string) $response->json('data.files.0.url'), PHP_URL_PATH);
    $publicPrefix = parse_url((string) config('filesystems.disks.public.url'), PHP_URL_PATH);
    expect($storedFiles)->toHaveCount(1);
    expect($path)->toBe(rtrim((string) $publicPrefix, '/').'/'.$storedFiles[0])->not->toContain('..');
    expect(Storage::disk('public')->get($storedFiles[0]))->not->toBe('');
});

it('wires public media urls to the standard Laravel storage link in container deployments', function () {
    $links = config('filesystems.links');
    $dockerfile = file_get_contents(base_path('Dockerfile'));

    expect(config('paytosocial.media_disk'))->toBe('public')
        ->and(config('filesystems.disks.public.root'))->toBe(storage_path('app/public'))
        ->and($links)->toBeArray()->toHaveKey(public_path('storage'), storage_path('app/public'))
        ->and($dockerfile)->toBeString()->toContain('php artisan storage:link');
});

it('allows content-capable session members to upload through an explicit workspace route', function (string $role) {
    Storage::fake('public');
    $member = WorkspaceMember::factory()->create(['role' => $role]);

    $this->actingAs($member->user)->post("/api/v1/workspaces/{$member->workspace_id}/media", [
        'files' => [UploadedFile::fake()->image('photo.png')],
    ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.total', 1);

    expect(Storage::disk('public')->allFiles("media/{$member->workspace_id}"))->toHaveCount(1);
})->with(['owner', 'admin', 'member']);

it('denies session media uploads to viewers before storing files', function () {
    Storage::fake('public');
    $viewer = WorkspaceMember::factory()->create(['role' => 'viewer']);

    $this->actingAs($viewer->user)->post("/api/v1/workspaces/{$viewer->workspace_id}/media", [
        'files' => [UploadedFile::fake()->image('photo.png')],
    ], ['Accept' => 'application/json'])->assertForbidden();

    expect(Storage::disk('public')->allFiles("media/{$viewer->workspace_id}"))->toBe([]);
});

it('denies a viewer before validating malformed media', function () {
    Storage::fake('public');
    $viewer = WorkspaceMember::factory()->create(['role' => 'viewer']);

    $this->actingAs($viewer->user)->postJson("/api/v1/workspaces/{$viewer->workspace_id}/media", [
        'files' => ['not-an-upload'],
    ])->assertForbidden();

    expect(Storage::disk('public')->allFiles("media/{$viewer->workspace_id}"))->toBe([]);
});

it('conceals cross-workspace session uploads before validating media', function () {
    Storage::fake('public');
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    $foreign = WorkspaceMember::factory()->create(['role' => 'owner']);

    $this->actingAs($member->user)->postJson("/api/v1/workspaces/{$foreign->workspace_id}/media", [
        'files' => ['not-an-upload'],
    ])->assertNotFound();

    expect(Storage::disk('public')->allFiles("media/{$foreign->workspace_id}"))->toBe([]);
});

it('rejects unknown and mixed media principals', function () {
    [, $apiKey] = mediaApiKey();
    $member = WorkspaceMember::factory()->create(['role' => 'member']);
    $apiKey->load('workspace');

    $mixed = UploadMediaRequest::create('/api/v1/media', 'POST');
    $mixed->setUserResolver(fn () => $member->user);
    $mixed->attributes->set('principal_type', 'api_key');
    $mixed->attributes->set('api_key', $apiKey);
    $mixed->attributes->set('workspace', $apiKey->workspace);

    $unknown = UploadMediaRequest::create('/api/v1/media', 'POST');
    $unknown->attributes->set('principal_type', 'unknown');

    expect($mixed->authorize())->toBeFalse()
        ->and($unknown->authorize())->toBeFalse();
});

it('returns 422 and writes nothing for invalid upload counts sizes and server-inspected mime types', function (array $files, string $field) {
    Storage::fake('public');
    [$rawKey, $apiKey] = mediaApiKey();
    $files = array_map(fn ($file) => $file instanceof Closure ? $file() : $file, $files);

    $this->withToken($rawKey)->post('/api/v1/media', ['files' => $files], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['errors' => [$field]]]]);
    expect(Storage::disk('public')->allFiles("media/{$apiKey->workspace_id}"))->toBe([]);
})->with([
    'missing' => [[], 'files'],
    'empty' => [[fn () => UploadedFile::fake()->create('empty.png', 0, 'image/png')], 'files.0'],
    'size' => [[fn () => UploadedFile::fake()->create('big.mp4', 51201, 'video/mp4')], 'files.0'],
    'executable extension' => [[fn () => UploadedFile::fake()->create('shell.php', 10, 'image/png')], 'files.0'],
]);

it('rejects a browser MIME claim when server inspection finds executable content', function () {
    Storage::fake('public');
    [$rawKey, $apiKey] = mediaApiKey();
    $path = tempnam(sys_get_temp_dir(), 'task10-media-');
    expect($path)->toBeString();
    file_put_contents($path, '<?php echo "unsafe";');

    try {
        $file = new UploadedFile($path, 'photo.jpg', 'image/jpeg', UPLOAD_ERR_OK, true);
        $this->withToken($rawKey)->post('/api/v1/media', ['files' => [$file]], ['Accept' => 'application/json'])
            ->assertUnprocessable();
        expect(Storage::disk('public')->allFiles("media/{$apiKey->workspace_id}"))->toBe([]);
    } finally {
        unlink($path);
    }
});

it('accepts each supported media MIME type', function (string $filename, string $mime) {
    Storage::fake('public');
    [$rawKey, $apiKey] = mediaApiKey();

    $this->withToken($rawKey)->post('/api/v1/media', [
        'files' => [UploadedFile::fake()->create($filename, 10, $mime)],
    ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.files.0.type', $mime);
    expect(Storage::disk('public')->allFiles("media/{$apiKey->workspace_id}"))->toHaveCount(1);
})->with([
    'JPEG' => ['photo.jpg', 'image/jpeg'],
    'GIF' => ['photo.gif', 'image/gif'],
    'WebP' => ['photo.webp', 'image/webp'],
    'MP4' => ['clip.mp4', 'video/mp4'],
    'QuickTime' => ['clip.mov', 'video/quicktime'],
    'AVI' => ['clip.avi', 'video/x-msvideo'],
    'WebM' => ['clip.webm', 'video/webm'],
    'Matroska' => ['clip.mkv', 'video/x-matroska'],
]);

it('accepts a nonempty file smaller than one kilobyte', function () {
    Storage::fake('public');
    [$rawKey, $apiKey] = mediaApiKey();

    $this->withToken($rawKey)->post('/api/v1/media', [
        'files' => [UploadedFile::fake()->createWithContent('tiny.png', 'x')],
    ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.files.0.size', 1);
    expect(Storage::disk('public')->allFiles("media/{$apiKey->workspace_id}"))->toHaveCount(1);
});

it('writes no files when any file fails validation', function () {
    Storage::fake('public');
    [$rawKey, $apiKey] = mediaApiKey();

    $this->withToken($rawKey)->post('/api/v1/media', ['files' => [
        UploadedFile::fake()->image('valid.png')->size(10),
        UploadedFile::fake()->create('shell.php', 10, 'image/png'),
    ]], ['Accept' => 'application/json'])->assertUnprocessable();
    expect(Storage::disk('public')->allFiles("media/{$apiKey->workspace_id}"))->toBe([]);
});

it('returns 422 when more than ten files are uploaded', function () {
    Storage::fake('public');
    [$rawKey, $apiKey] = mediaApiKey();
    $files = collect(range(1, 11))->map(fn (int $number) => UploadedFile::fake()->image("{$number}.png"))->all();

    $this->withToken($rawKey)->post('/api/v1/media', ['files' => $files], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['errors' => ['files']]]]);
    expect(Storage::disk('public')->allFiles("media/{$apiKey->workspace_id}"))->toBe([]);
});

it('removes only files written by the request when storage fails partway', function () {
    Storage::fake('public');
    [$rawKey, $apiKey] = mediaApiKey();
    $realDisk = Storage::disk('public');
    $existing = "media/{$apiKey->workspace_id}/existing.png";
    $realDisk->put($existing, 'keep');
    $calls = 0;
    $disk = Mockery::mock(FilesystemAdapter::class)->makePartial();
    $disk->shouldReceive('putFile')->twice()->andReturnUsing(function (string $path, UploadedFile $file) use (&$calls, $realDisk) {
        $calls++;
        if ($calls === 2) {
            throw new RuntimeException('storage unavailable');
        }

        return $realDisk->putFile($path, $file);
    });
    $disk->shouldReceive('url')->once()->andReturnUsing(fn (string $path) => $realDisk->url($path));
    $disk->shouldReceive('delete')->once()->andReturnUsing(fn (array|string $paths) => $realDisk->delete($paths));
    Storage::set('public', $disk);

    $this->withToken($rawKey)->post('/api/v1/media', ['files' => [
        UploadedFile::fake()->image('one.png')->size(10),
        UploadedFile::fake()->image('two.png')->size(10),
    ]], ['Accept' => 'application/json'])->assertServerError();
    expect($realDisk->allFiles("media/{$apiKey->workspace_id}"))->toBe([$existing]);
});

it('requires a media write API key and rejects other scopes', function () {
    Storage::fake('public');
    $file = UploadedFile::fake()->image('photo.png');
    $this->post('/api/v1/media', ['files' => [$file]], ['Accept' => 'application/json'])->assertUnauthorized();
    [$rawKey] = mediaApiKey(['media:read']);
    $this->withToken($rawKey)->post('/api/v1/media', ['files' => [$file]], ['Accept' => 'application/json'])->assertForbidden();
});
