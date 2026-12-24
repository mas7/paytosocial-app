<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_accounts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('platform', ['twitter', 'facebook', 'instagram', 'linkedin', 'youtube', 'tiktok', 'pinterest', 'snapchat', 'threads']);
            $table->string('remote_account_id');
            $table->string('account_username');
            $table->string('account_name');
            $table->text('profile_picture_url')->nullable();
            $table->text('access_token');
            $table->text('refresh_token')->nullable();
            $table->timestampTz('access_token_expires_at')->nullable();
            $table->timestampTz('refresh_token_expires_at')->nullable();
            $table->enum('connection_status', ['active', 'reconnect_required', 'disconnected'])->default('active');
            $table->string('account_type')->nullable();
            $table->string('organization_id')->nullable();
            $table->string('organization_name')->nullable();
            $table->jsonb('metadata')->default('{}');
            $table->timestampsTz();

            $table->unique(['workspace_id', 'platform', 'remote_account_id']);
            $table->index('user_id');
        });
        DB::statement("ALTER TABLE social_accounts ADD CONSTRAINT social_accounts_metadata_object_check CHECK (jsonb_typeof(metadata) = 'object')");
    }

    public function down(): void
    {
        Schema::dropIfExists('social_accounts');
    }
};
