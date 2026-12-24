<?php

namespace App\Modules\Templates\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Templates\Models\PostTemplate;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Facades\Gate;

class CreateTemplate
{
    /** @param array<string, mixed> $values */
    public function execute(User $actor, Workspace $workspace, array $values): PostTemplate
    {
        Gate::forUser($actor)->authorize('create', [PostTemplate::class, $workspace]);

        return PostTemplate::create(array_merge($values, [
            'workspace_id' => $workspace->id,
            'created_by' => $actor->id,
        ]))->refresh();
    }
}
