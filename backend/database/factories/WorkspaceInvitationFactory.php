<?php

namespace Database\Factories;

use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceInvitation;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<WorkspaceInvitation> */
class WorkspaceInvitationFactory extends Factory
{
    protected $model = WorkspaceInvitation::class;

    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'email' => fake()->unique()->safeEmail(),
            'role' => 'member',
            'status' => 'pending',
            'token_hash' => hash('sha256', random_bytes(32)),
            'expires_at' => now()->addDays(7),
        ];
    }
}
