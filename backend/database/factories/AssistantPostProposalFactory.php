<?php

namespace Database\Factories;

use App\Modules\Assistant\Models\AssistantConversation;
use App\Modules\Assistant\Models\AssistantPostProposal;
use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AssistantPostProposal> */
class AssistantPostProposalFactory extends Factory
{
    protected $model = AssistantPostProposal::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'user_id' => User::factory(),
            'conversation_id' => fn (array $attributes) => AssistantConversation::factory()->create([
                'workspace_id' => $attributes['workspace_id'],
                'user_id' => $attributes['user_id'],
            ])->id,
            'content' => fake()->sentence(),
            'channel_ids' => [],
            'scheduled_for' => null,
            'status' => 'pending',
            'expires_at' => now()->addDay(),
        ];
    }
}
