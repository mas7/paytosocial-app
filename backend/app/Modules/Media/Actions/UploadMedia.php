<?php

namespace App\Modules\Media\Actions;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class UploadMedia
{
    /**
     * @param  list<UploadedFile>  $files
     * @return array{files: list<array{url: string, filename: string, size: int, type: string}>, total: int}
     */
    public function execute(string $workspaceId, array $files): array
    {
        $disk = Storage::disk(config('paytosocial.media_disk'));
        $written = [];

        try {
            $uploaded = [];
            foreach ($files as $file) {
                $path = $disk->putFile("media/{$workspaceId}", $file);
                if ($path === false) {
                    throw new RuntimeException('Media storage failed.');
                }
                $written[] = $path;
                $uploaded[] = [
                    'url' => $disk->url($path),
                    'filename' => $file->getClientOriginalName(),
                    'size' => $file->getSize(),
                    'type' => (string) $file->getMimeType(),
                ];
            }

            return ['files' => $uploaded, 'total' => count($uploaded)];
        } catch (Throwable $exception) {
            if ($written !== []) {
                $disk->delete($written);
            }

            throw $exception;
        }
    }
}
