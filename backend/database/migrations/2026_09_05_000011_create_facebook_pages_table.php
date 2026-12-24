<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('facebook_pages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('social_account_id')->constrained()->cascadeOnDelete();
            $table->string('page_id');
            $table->string('page_name');
            $table->string('page_username')->nullable();
            $table->text('profile_picture_url')->nullable();
            $table->text('access_token')->nullable();
            $table->timestampTz('token_expires_at')->nullable();
            $table->boolean('is_page_admin')->default(false);
            $table->boolean('is_active')->default(true);
            $table->jsonb('metadata')->default('{}');
            $table->timestampsTz();

            $table->unique(['social_account_id', 'page_id']);
        });
        DB::statement("ALTER TABLE facebook_pages ADD CONSTRAINT facebook_pages_metadata_object_check CHECK (jsonb_typeof(metadata) = 'object')");
    }

    public function down(): void
    {
        Schema::dropIfExists('facebook_pages');
    }
};
