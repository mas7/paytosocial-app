<?php

namespace Database\Factories;

use App\Modules\Webhooks\Enums\WebhookEventType;
use App\Modules\Webhooks\Models\Webhook;
use App\Modules\Webhooks\Support\WebhookSignature;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Webhook> */
class WebhookFactory extends Factory
{
    protected $model = Webhook::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'url' => 'https://hooks.example.com/'.fake()->slug(2),
            'events' => array_column(WebhookEventType::cases(), 'value'),
            'secret' => WebhookSignature::generateSecret(),
            'status' => 'active',
        ];
    }
}
