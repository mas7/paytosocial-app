<?php

namespace App\Modules\Media\Actions;

use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Copies existing public uploads to the configured object store, verifies bytes, and leaves originals intact. */
class ImportLocalMedia
{
    public function execute(): int
    {
        $name = (string) config('paytosocial.media_disk');
        if ($name === 'public') {
            throw new RuntimeException('Choose an object-storage media disk before importing.');
        }

        $source = Storage::disk('public');
        $target = Storage::disk($name);
        $count = 0;
        foreach (['media', 'avatars'] as $directory) {
            foreach ($source->allFiles($directory) as $path) {
                if (! $target->exists($path)) {
                    $stream = $source->readStream($path);
                    if (! is_resource($stream)) {
                        throw new RuntimeException("Cannot read {$path}.");
                    }
                    try {
                        if (! $target->put($path, $stream, ['ContentType' => $source->mimeType($path)])) {
                            throw new RuntimeException("Cannot copy {$path}.");
                        }
                    } finally {
                        fclose($stream);
                    }
                }

                if ($this->checksum($source->readStream($path)) !== $this->checksum($target->readStream($path))) {
                    throw new RuntimeException("Content mismatch for {$path}; neither copy was deleted or overwritten.");
                }
                $count++;
            }
        }

        return $count;
    }

    /** @param resource|null $stream */
    private function checksum($stream): string
    {
        if (! is_resource($stream)) {
            throw new RuntimeException('Cannot read media for verification.');
        }
        try {
            $hash = hash_init('sha256');
            hash_update_stream($hash, $stream);

            return hash_final($hash);
        } finally {
            fclose($stream);
        }
    }
}
