<?php

namespace Database\Factories;

use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Enums\WorkspaceRole;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<WorkspaceMember> */
class WorkspaceMemberFactory extends Factory
{
    protected $model = WorkspaceMember::class;

    public function definition(): array
    {
        return ['workspace_id' => Workspace::factory(), 'user_id' => User::factory(), 'role' => 'member', 'joined_at' => now()];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (WorkspaceMember $member): void {
            if ($member->role !== WorkspaceRole::Owner) {
                WorkspaceFactory::ensureOwner($member->workspace);
            }
        });
    }
}
