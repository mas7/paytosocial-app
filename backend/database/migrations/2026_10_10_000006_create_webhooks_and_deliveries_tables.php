<?php

use App\Modules\Webhooks\Enums\WebhookDeliveryStatus;
use App\Modules\Webhooks\Enums\WebhookEventType;
use App\Modules\Webhooks\Enums\WebhookStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Customer webhook endpoints and their deliveries. The signing secret is
     * encrypted by the model; each delivery keeps the exact signed body so
     * retries and redeliveries send identical bytes under the same event ID.
     */
    public function up(): void
    {
        Schema::create('webhooks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->text('url');
            $table->jsonb('events');
            $table->text('secret');
            $table->enum('status', array_column(WebhookStatus::cases(), 'value'))->default(WebhookStatus::Active->value);
            // Consecutive deliveries that exhausted their retries.
            $table->unsignedInteger('failure_count')->default(0);
            $table->timestampTz('last_failure_at')->nullable();
            $table->timestampTz('last_success_at')->nullable();
            $table->timestampsTz();

            $table->index(['workspace_id', 'status']);
        });

        Schema::create('webhook_deliveries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('webhook_id')->constrained()->cascadeOnDelete();
            $table->string('event_id', 40);
            $table->enum('event_type', array_column(WebhookEventType::cases(), 'value'));
            $table->text('payload');
            $table->enum('status', array_column(WebhookDeliveryStatus::cases(), 'value'))->default(WebhookDeliveryStatus::Pending->value);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('last_response_status')->nullable();
            $table->string('last_error', 255)->nullable();
            $table->timestampTz('next_attempt_at')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->timestampsTz();

            $table->unique(['webhook_id', 'event_id']);
            $table->index(['webhook_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_deliveries');
        Schema::dropIfExists('webhooks');
    }
};
