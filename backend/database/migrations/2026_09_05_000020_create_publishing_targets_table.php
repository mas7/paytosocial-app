<?php

use App\Modules\Publishing\Enums\PublishingTargetStatus;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publishing_targets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('post_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('social_account_id')->constrained()->cascadeOnDelete();
            $table->enum('platform', array_column(SocialPlatform::cases(), 'value'));
            $table->enum('status', array_column(PublishingTargetStatus::cases(), 'value'))->default(PublishingTargetStatus::Pending->value);
            $table->jsonb('platform_settings')->default('{}');
            $table->string('external_post_id')->nullable();
            $table->text('external_url')->nullable();
            // Provider handle for an accepted but unconfirmed post, e.g. a TikTok publish_id.
            $table->string('provider_reference')->nullable();
            $table->string('error_code')->nullable();
            $table->text('error_message')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('last_activity_at')->nullable();
            $table->timestampsTz();

            $table->unique(['post_id', 'social_account_id']);
            $table->index(['workspace_id', 'status']);
            $table->index(['social_account_id', 'published_at']);
        });
        DB::statement("ALTER TABLE publishing_targets ADD CONSTRAINT publishing_targets_platform_settings_object_check CHECK (jsonb_typeof(platform_settings) = 'object')");
    }

    public function down(): void
    {
        Schema::dropIfExists('publishing_targets');
    }
};
