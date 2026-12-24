<?php

namespace App\Modules\DeveloperPlatform\Actions;

use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateApiKey
{
    /**
     * @param  list<string>  $scopes
     * @param  list<string>|null  $ipWhitelist
     * @return array{api_key: WorkspaceApiKey, raw_key: string}
     */
    public function execute(
        User $actor,
        Workspace $workspace,
        string $name,
        array $scopes,
        ?string $expiresAt,
        ?array $ipWhitelist,
    ): array {
        return DB::transaction(function () use ($actor, $workspace, $name, $scopes, $expiresAt, $ipWhitelist): array {
            $actor = User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $workspace = Workspace::whereKey($workspace->id)->lockForUpdate()->firstOrFail();
            Gate::forUser($actor)->authorize('create', [WorkspaceApiKey::class, $workspace]);

            if (WorkspaceApiKey::where('workspace_id', $workspace->id)->where('name', $name)->exists()) {
                throw ValidationException::withMessages(['name' => ['The name has already been taken.']]);
            }

            $rawKey = 'ptsl_live_'.Str::random(20);
            $apiKey = WorkspaceApiKey::create([
                'workspace_id' => $workspace->id,
                'created_by' => $actor->id,
                'name' => $name,
                'key_hash' => hash('sha256', $rawKey),
                'key_prefix' => substr($rawKey, 0, 8),
                'scopes' => array_values(array_unique($scopes)),
                'status' => 'active',
                'expires_at' => $expiresAt,
                'last_used_at' => null,
                'ip_whitelist' => $ipWhitelist,
            ]);

            return ['api_key' => $apiKey, 'raw_key' => $rawKey];
        });
    }
}
