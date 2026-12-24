<?php

namespace Database\Factories;

use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<WorkspaceApiKey> */
class WorkspaceApiKeyFactory extends Factory
{
    protected $model = WorkspaceApiKey::class;

    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'created_by' => User::factory(),
            'name' => fake()->unique()->words(2, true),
            'key_hash' => hash('sha256', fake()->unique()->uuid()),
            'key_prefix' => 'ptsl_liv',
            'scopes' => ['posts:read'],
            'status' => 'active',
            'expires_at' => null,
            'last_used_at' => null,
            'ip_whitelist' => null,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (WorkspaceApiKey $key): void {
            WorkspaceFactory::ensureOwner($key->workspace);
        });
    }
}
