<?php

namespace App\Modules\SocialAccounts\Actions;

use App\Modules\SocialAccounts\Data\Destination;
use App\Modules\Webhooks\Contracts\ResolvesHostnames;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\IpUtils;
use Throwable;

/** Copies provider photos to media storage before database transactions; a failed refresh keeps the saved copy. */
class CacheProfileImage
{
    private const MAX_BYTES = 2 * 1024 * 1024;

    private const HOSTS = ['fbcdn.net', 'cdninstagram.com', 'licdn.com', 'pinimg.com', 'googleusercontent.com', 'yt3.ggpht.com', 'twimg.com', 'tiktokcdn.com', 'tiktokcdn-us.com', 'tiktokcdn-eu.com', 'tiktokcdn-eu.net'];

    public function __construct(private ResolvesHostnames $resolver) {}

    public function destination(string $workspaceId, Destination $destination): Destination
    {
        return new Destination(
            $destination->externalId, $destination->platform, $destination->kind,
            $destination->name, $destination->handle,
            $this->execute($workspaceId, $destination->platform->value.':'.$destination->externalId, $destination->avatarUrl),
            $destination->canPublish, $destination->reason, $destination->accessToken(),
        );
    }

    public function execute(string $workspaceId, string $identity, ?string $url): ?string
    {
        if ($url === null || ! $this->allowedUrl($url)) {
            return $url;
        }

        $disk = Storage::disk((string) config('paytosocial.media_disk'));
        $path = $this->path($workspaceId, $identity);
        $fallback = $url;

        try {
            if ($disk->exists($path)) {
                $fallback = $this->url($path);
            }

            $host = (string) parse_url($url, PHP_URL_HOST);
            $addresses = $this->resolver->resolve($host);
            if ($addresses === []) {
                return $fallback;
            }
            foreach ($addresses as $address) {
                if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false
                    || IpUtils::checkIp($address, [...IpUtils::PRIVATE_SUBNETS, '224.0.0.0/4', 'ff00::/8', '64:ff9b::/96'])) {
                    return $fallback;
                }
            }

            $address = str_contains($addresses[0], ':') ? '['.$addresses[0].']' : $addresses[0];
            $response = Http::timeout(5)->connectTimeout(3)->withoutRedirecting()
                ->withOptions([
                    'curl' => [CURLOPT_RESOLVE => ["{$host}:443:{$address}"]],
                    'progress' => static function (float $total, float $downloaded): void {
                        if ($total > self::MAX_BYTES || $downloaded > self::MAX_BYTES) {
                            throw new RuntimeException('Profile image exceeds the size limit.');
                        }
                    },
                ])
                ->get($url);
            $body = $response->toPsrResponse()->getBody();
            try {
                if (! $response->successful()) {
                    return $fallback;
                }
                $bytes = '';
                while (! $body->eof() && strlen($bytes) <= self::MAX_BYTES) {
                    $bytes .= $body->read(min(65536, self::MAX_BYTES + 1 - strlen($bytes)));
                }
            } finally {
                $body->close();
            }

            $image = @getimagesizefromstring($bytes);
            if (strlen($bytes) > self::MAX_BYTES || $image === false
                || ! in_array($image['mime'], ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
                return $fallback;
            }

            return $disk->put($path, $bytes, ['ContentType' => $image['mime'], 'CacheControl' => 'public, max-age=300'])
                ? $this->url($path) : $fallback;
        } catch (Throwable) {
            // Never log signed provider URLs or storage credentials.
            Log::warning('Profile image cache unavailable.', ['workspace_id' => $workspaceId]);

            return $fallback;
        }
    }

    private function allowedUrl(string $url): bool
    {
        $parts = parse_url($url);
        if ($parts === false || ($parts['scheme'] ?? '') !== 'https'
            || isset($parts['user']) || isset($parts['pass']) || ($parts['port'] ?? 443) !== 443) {
            return false;
        }

        $host = strtolower($parts['host'] ?? '');
        foreach (self::HOSTS as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.'.$allowed)) {
                return true;
            }
        }

        return false;
    }

    public function forget(string $workspaceId, string $identity): void
    {
        Storage::disk((string) config('paytosocial.media_disk'))->delete($this->path($workspaceId, $identity));
    }

    private function path(string $workspaceId, string $identity): string
    {
        return 'avatars/'.$workspaceId.'/'.hash_hmac('sha256', $identity, (string) config('app.key')).'.img';
    }

    private function url(string $path): string
    {
        $base = config('paytosocial.profile_image_url');

        return is_string($base) && $base !== '' ? rtrim($base, '/').'/'.$path
            : Storage::disk((string) config('paytosocial.media_disk'))->url($path);
    }
}
