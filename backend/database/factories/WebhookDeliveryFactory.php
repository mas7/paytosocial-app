<?php

namespace Database\Factories;

use App\Modules\Webhooks\Models\Webhook;
use App\Modules\Webhooks\Models\WebhookDelivery;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<WebhookDelivery> */
class WebhookDeliveryFactory extends Factory
{
    protected $model = WebhookDelivery::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'webhook_id' => Webhook::factory(),
            'event_id' => 'msg_'.Str::ulid(),
            'event_type' => 'post.created',
            'payload' => '{"type":"post.created","timestamp":"2026-10-10T12:00:00.000000Z","data":{"post_id":"p-1"}}',
            'status' => 'pending',
            'attempts' => 0,
        ];
    }
}
