<?php

namespace Database\Factories;

use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Enums\WorkspaceRole;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Workspace> */
class WorkspaceFactory extends Factory
{
    protected $model = Workspace::class;

    public function definition(): array
    {
        return ['name' => fake()->company(), 'slug' => fake()->unique()->uuid()];
    }

    /**
     * Product access follows the workspace owner's trial or subscription, so
     * workspaces built for tests get an owner on trial when none was created.
     */
    public static function ensureOwner(Workspace $workspace): void
    {
        $hasOwner = $workspace->members()
            ->where('role', WorkspaceRole::Owner)
            ->exists();

        if ($hasOwner) {
            return;
        }

        $workspace->members()->create([
            'user_id' => User::factory()->create()->id,
            'role' => WorkspaceRole::Owner,
            'joined_at' => now(),
        ]);
    }
}
