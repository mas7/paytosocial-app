<?php

namespace App\Modules\Media\Queries;

use Illuminate\Support\Facades\Storage;

/**
 * Decides whether a media URL points at a file uploaded for the workspace.
 * Providers download whatever URL they receive, so posts may only reference
 * this workspace's own uploads, never arbitrary or internal addresses.
 */
class WorkspaceMediaLocation
{
    public function contains(string $workspaceId, string $url): bool
    {
        $prefix = Storage::disk((string) config('paytosocial.media_disk'))->url("media/{$workspaceId}/");
        $file = substr($url, strlen($prefix));

        return str_starts_with($url, $prefix)
            && $file !== ''
            && ! $this->hasPathTraversal($file);
    }

    private function hasPathTraversal(string $file): bool
    {
        $decoded = rawurldecode($file);

        return str_contains($decoded, '..')
            || str_contains($decoded, '/')
            || str_contains($decoded, '\\')
            || str_contains($decoded, '?')
            || str_contains($decoded, '#');
    }
}
