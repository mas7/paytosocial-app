<?php

namespace App\Modules\DeveloperPlatform\Actions;

use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class RevokeApiKey
{
    public function execute(User $actor, Workspace $workspace, string $apiKeyId): void
    {
        DB::transaction(function () use ($actor, $workspace, $apiKeyId): void {
            Workspace::whereKey($workspace->id)->lockForUpdate()->firstOrFail();
            $apiKey = WorkspaceApiKey::where('workspace_id', $workspace->id)
                ->whereKey($apiKeyId)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('revoke', $apiKey);
            $apiKey->update(['status' => 'revoked']);
        });
    }
}
