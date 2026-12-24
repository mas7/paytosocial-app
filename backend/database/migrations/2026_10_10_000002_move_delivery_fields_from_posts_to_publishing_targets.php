<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A post can go to several accounts, so the account, provider IDs,
     * settings, and errors live on its publishing targets. The post keeps a
     * summary status, including "partially_published".
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE posts DROP CONSTRAINT posts_platform_settings_object_check');

        Schema::table('posts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('social_account_id');
            $table->dropColumn(['platform_post_id', 'platform_post_url', 'platform_settings', 'error_message']);
        });

        DB::statement('ALTER TABLE posts DROP CONSTRAINT posts_status_check');
        DB::statement("ALTER TABLE posts ADD CONSTRAINT posts_status_check CHECK (status IN ('draft', 'scheduled', 'publishing', 'published', 'partially_published', 'failed'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE posts DROP CONSTRAINT posts_status_check');
        DB::statement("ALTER TABLE posts ADD CONSTRAINT posts_status_check CHECK (status IN ('draft', 'scheduled', 'publishing', 'published', 'failed'))");

        Schema::table('posts', function (Blueprint $table): void {
            $table->foreignUuid('social_account_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('platform_post_id')->nullable();
            $table->text('platform_post_url')->nullable();
            $table->jsonb('platform_settings')->nullable();
            $table->text('error_message')->nullable();
        });
    }
};
