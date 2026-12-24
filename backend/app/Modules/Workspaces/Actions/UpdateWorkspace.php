<?php

namespace App\Modules\Workspaces\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Enums\WorkspacePermission;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class UpdateWorkspace
{
    public function execute(User $actor, Workspace $workspace, string $name, string $slug): Workspace
    {
        try {
            return DB::transaction(function () use ($actor, $workspace, $name, $slug): Workspace {
                $workspace = Workspace::whereKey($workspace->id)->lockForUpdate()->firstOrFail();
                Gate::forUser($actor)->authorize('permission', [$workspace, WorkspacePermission::EditSettings]);
                $workspace->update(['name' => $name, 'slug' => $slug]);

                return $workspace;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['slug' => ['The slug has already been taken.']]);
        }
    }
}
