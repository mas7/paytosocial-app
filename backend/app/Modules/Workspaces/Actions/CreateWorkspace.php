<?php

namespace App\Modules\Workspaces\Actions;

use App\Modules\Billing\Queries\SubscriptionAccess;
use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Enums\WorkspaceRole;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates a workspace owned by the given user. Workspaces are unlimited, but
 * the owner needs an active subscription or free trial to create one.
 */
class CreateWorkspace
{
    public function __construct(private SubscriptionAccess $subscriptionAccess) {}

    public function execute(User $owner, string $name): Workspace
    {
        $this->subscriptionAccess->ensureAccess($owner);

        return DB::transaction(function () use ($owner, $name): Workspace {
            $workspace = Workspace::create([
                'name' => $name,
                'slug' => substr(Str::slug($name) ?: 'workspace', 0, 13).'-'.Str::uuid(),
                'settings' => (object) [],
            ]);
            $workspace->members()->create(['user_id' => $owner->id, 'role' => WorkspaceRole::Owner, 'joined_at' => now()]);

            return $workspace;
        });
    }
}
