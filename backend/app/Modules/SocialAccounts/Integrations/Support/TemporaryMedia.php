<?php

namespace App\Modules\SocialAccounts\Integrations\Support;

use App\Modules\SocialAccounts\Exceptions\MediaUnavailable;
use Closure;
use Generator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * A post's media file downloaded to a temporary file, so large videos are
 * streamed to providers in chunks instead of being held in memory. The file
 * only exists while the callback given to download() runs.
 */
final class TemporaryMedia
{
    private function __construct(
        public readonly string $path,
        public readonly int $size,
        public readonly string $contentType,
    ) {}

    /**
     * @template TResult
     *
     * @param  Closure(self): TResult  $callback
     * @return TResult
     */
    public static function download(string $url, Closure $callback): mixed
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'media-');

        try {
            return $callback(self::fetch($url, $path));
        } finally {
            @unlink($path);
        }
    }

    public function read(int $offset, int $length): string
    {
        $contents = file_get_contents($this->path, false, null, $offset, $length);

        return $contents === false ? throw new MediaUnavailable : $contents;
    }

    /**
     * Reads the duration from an MP4 or MOV movie header (moov/mvhd), which
     * may sit before or after the media data. Returns null for other formats,
     * so the platform makes the call.
     */
    public function durationInSeconds(): ?float
    {
        $handle = fopen($this->path, 'rb');

        try {
            $moov = $this->findBox($handle, 'moov', 0, $this->size);
            $mvhd = $moov === null ? null : $this->findBox($handle, 'mvhd', $moov[0], $moov[1]);

            if ($mvhd === null) {
                return null;
            }

            fseek($handle, $mvhd[0]);
            $header = (string) fread($handle, 32);

            [$timescale, $duration] = ord($header[0] ?? "\0") === 1
                ? [unpack('N', substr($header, 20, 4))[1] ?? 0, unpack('J', substr($header, 24, 8))[1] ?? 0]
                : [unpack('N', substr($header, 12, 4))[1] ?? 0, unpack('N', substr($header, 16, 4))[1] ?? 0];

            return $timescale > 0 ? $duration / $timescale : null;
        } finally {
            fclose($handle);
        }
    }

    /** @return Generator<int, string> */
    public function chunks(int $chunkSize): Generator
    {
        $handle = fopen($this->path, 'rb');

        try {
            while (! feof($handle)) {
                $chunk = fread($handle, $chunkSize);

                if ($chunk !== false && $chunk !== '') {
                    yield $chunk;
                }
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * Finds an ISO base media box between two offsets.
     *
     * @param  resource  $handle
     * @return array{0: int, 1: int}|null the start and end offsets of the box body
     */
    private function findBox($handle, string $type, int $start, int $end): ?array
    {
        $offset = $start;

        while ($offset + 8 <= $end) {
            fseek($handle, $offset);
            $header = (string) fread($handle, 8);

            if (strlen($header) < 8) {
                return null;
            }

            $size = unpack('N', substr($header, 0, 4))[1] ?? 0;
            $headerSize = 8;

            if ($size === 1) {
                $size = unpack('J', (string) fread($handle, 8))[1] ?? 0;
                $headerSize = 16;
            } elseif ($size === 0) {
                $size = $end - $offset;
            }

            if ($size < $headerSize) {
                return null;
            }

            if (substr($header, 4, 4) === $type) {
                return [$offset + $headerSize, min($offset + $size, $end)];
            }

            $offset += $size;
        }

        return null;
    }

    private static function fetch(string $url, string $path): self
    {
        $disk = Storage::disk((string) config('paytosocial.media_disk'));
        $prefix = $disk->url('media/');
        if (str_starts_with($url, $prefix)) {
            $key = substr($url, strlen($prefix));
            if (preg_match('~^[A-Za-z0-9_-]+/[A-Za-z0-9_-]+\.[A-Za-z0-9]+$~D', $key) !== 1) {
                throw new MediaUnavailable;
            }

            try {
                $source = $disk->readStream('media/'.$key);
                if (! is_resource($source)) {
                    throw new MediaUnavailable;
                }
                $target = fopen($path, 'wb');
                try {
                    $size = stream_copy_to_stream($source, $target);
                } finally {
                    fclose($source);
                    fclose($target);
                }
                if ($size === false || $size === 0) {
                    throw new MediaUnavailable;
                }

                return new self($path, $size, (string) $disk->mimeType('media/'.$key));
            } catch (Throwable) {
                throw new MediaUnavailable;
            }
        }

        try {
            $response = Http::timeout(300)
                ->sink($path)
                ->get($url);
        } catch (ConnectionException) {
            throw new MediaUnavailable;
        }

        if ($response->failed()) {
            throw new MediaUnavailable;
        }

        clearstatcache(true, $path);
        $size = (int) filesize($path);

        if ($size === 0) {
            throw new MediaUnavailable;
        }

        return new self($path, $size, (string) $response->header('Content-Type'));
    }
}
