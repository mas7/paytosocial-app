<?php

namespace Database\Factories;

use App\Modules\Publishing\Models\Post;
use App\Modules\Publishing\Models\PublishingTarget;
use App\Modules\SocialAccounts\Models\Channel;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PublishingTarget> */
class PublishingTargetFactory extends Factory
{
    protected $model = PublishingTarget::class;

    public function definition(): array
    {
        return [
            'post_id' => Post::factory(),
            'workspace_id' => fn (array $attributes): string => Post::query()->findOrFail($attributes['post_id'])->workspace_id,
            'channel_id' => fn (array $attributes): string => Channel::factory()->create(['workspace_id' => $attributes['workspace_id']])->id,
            'platform' => fn (array $attributes): string => Channel::withTrashed()->findOrFail($attributes['channel_id'])->platform->value,
            'status' => 'pending',
            'platform_settings' => [],
        ];
    }
}
