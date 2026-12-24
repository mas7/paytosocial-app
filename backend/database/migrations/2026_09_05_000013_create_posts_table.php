<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('posts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('social_account_id')->constrained()->cascadeOnDelete();
            $table->text('content');
            $table->jsonb('media_urls')->default('[]');
            $table->enum('status', ['draft', 'scheduled', 'publishing', 'published', 'failed'])->default('draft');
            $table->timestampTz('scheduled_for')->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->string('platform_post_id')->nullable();
            $table->text('platform_post_url')->nullable();
            $table->jsonb('platform_settings')->nullable();
            $table->text('error_message')->nullable();
            $table->timestampsTz();

            $table->index(['workspace_id', 'status', 'scheduled_for']);
            $table->index(['workspace_id', 'created_at']);
        });
        DB::statement("ALTER TABLE posts ADD CONSTRAINT posts_media_urls_array_check CHECK (jsonb_typeof(media_urls) = 'array')");
        DB::statement("ALTER TABLE posts ADD CONSTRAINT posts_platform_settings_object_check CHECK (platform_settings IS NULL OR jsonb_typeof(platform_settings) = 'object')");
    }

    public function down(): void
    {
        Schema::dropIfExists('posts');
    }
};
