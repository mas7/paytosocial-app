<?php

namespace Database\Factories;

use App\Modules\Identity\Models\User;
use App\Modules\Publishing\Models\Post;
use App\Modules\Publishing\Models\PublishingTarget;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Post> */
class PostFactory extends Factory
{
    protected $model = Post::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'workspace_id' => Workspace::factory(),
            'content' => fake()->sentence(),
            'media_urls' => [],
            'status' => 'draft',
            'scheduled_for' => null,
            'published_at' => null,
        ];
    }

    /**
     * Adds a publishing target for the given channel (created in the post's
     * workspace when omitted).
     *
     * @param  array<string, mixed>  $attributes
     */
    public function forChannel(?Channel $channel = null, array $attributes = []): static
    {
        return $this->afterCreating(function (Post $post) use ($channel, $attributes): void {
            $channel ??= Channel::factory()->create(['workspace_id' => $post->workspace_id]);

            PublishingTarget::factory()->create(array_merge([
                'post_id' => $post->id,
                'workspace_id' => $post->workspace_id,
                'channel_id' => $channel->id,
                'platform' => $channel->platform->value,
            ], $attributes));
        });
    }
}
