<?php

namespace Database\Factories;

use App\Modules\Identity\Models\User;
use App\Modules\Templates\Models\PostTemplate;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PostTemplate> */
class PostTemplateFactory extends Factory
{
    protected $model = PostTemplate::class;

    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'created_by' => User::factory(),
            'name' => fake()->words(3, true),
            'description' => fake()->sentence(),
            'content' => fake()->paragraph(),
            'media_placeholders' => 0,
            'category' => 'other',
            'platforms' => [],
            'tags' => [],
            'usage_count' => 0,
        ];
    }
}
