<?php

namespace Database\Factories;

use App\Modules\SocialAccounts\Enums\ConnectionProvider;
use App\Modules\SocialAccounts\Enums\ConnectionStatus;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SocialConnection> */
class SocialConnectionFactory extends Factory
{
    protected $model = SocialConnection::class;

    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'connected_by_user_id' => null,
            'provider' => ConnectionProvider::FacebookLogin,
            'remote_user_id' => fake()->unique()->uuid(),
            'name' => fake()->name(),
            'avatar_url' => null,
            'access_token' => fake()->sha256(),
            'refresh_token' => null,
            'access_token_expires_at' => now()->addMonth(),
            'refresh_token_expires_at' => null,
            'scopes' => [],
            'status' => ConnectionStatus::Active,
        ];
    }
}
