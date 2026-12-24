<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_templates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->text('content');
            $table->unsignedSmallInteger('media_placeholders')->default(0);
            $table->enum('category', ['promotional', 'engagement', 'announcement', 'educational', 'other'])->default('other');
            $table->jsonb('platforms')->default('[]');
            $table->jsonb('tags')->default('[]');
            $table->unsignedBigInteger('usage_count')->default(0);
            $table->timestampsTz();

            $table->index(['workspace_id', 'category']);
            $table->index('created_by');
        });
        DB::statement('ALTER TABLE post_templates ADD CONSTRAINT post_templates_media_placeholders_check CHECK (media_placeholders BETWEEN 0 AND 10)');
        DB::statement('ALTER TABLE post_templates ADD CONSTRAINT post_templates_usage_count_check CHECK (usage_count >= 0)');
        DB::statement("ALTER TABLE post_templates ADD CONSTRAINT post_templates_platforms_array_check CHECK (jsonb_typeof(platforms) = 'array')");
        DB::statement("ALTER TABLE post_templates ADD CONSTRAINT post_templates_tags_array_check CHECK (jsonb_typeof(tags) = 'array')");
    }

    public function down(): void
    {
        Schema::dropIfExists('post_templates');
    }
};
