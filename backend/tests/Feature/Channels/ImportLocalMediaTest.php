<?php

use Illuminate\Support\Facades\Storage;

it('copies local media to object storage without deleting originals or overwriting existing objects', function () {
    Storage::fake('public');
    Storage::fake('s3');
    config(['paytosocial.media_disk' => 's3']);
    Storage::disk('public')->put('media/workspace/photo.png', 'image-bytes');

    $this->artisan('media:import-local')->assertSuccessful();
    expect(Storage::disk('s3')->get('media/workspace/photo.png'))->toBe('image-bytes');
    Storage::disk('public')->assertExists('media/workspace/photo.png');

    $this->artisan('media:import-local')->assertSuccessful();
    Storage::disk('s3')->put('media/workspace/photo.png', 'different');
    $this->artisan('media:import-local')->assertFailed();
    expect(Storage::disk('s3')->get('media/workspace/photo.png'))->toBe('different');
});
