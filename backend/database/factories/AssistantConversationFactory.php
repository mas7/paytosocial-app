<?php

namespace Database\Factories;

use App\Modules\Assistant\Models\AssistantConversation;
use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AssistantConversation> */
class AssistantConversationFactory extends Factory
{
    protected $model = AssistantConversation::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'user_id' => User::factory(),
            'title' => fake()->sentence(4),
            'last_message_at' => now(),
        ];
    }
}
