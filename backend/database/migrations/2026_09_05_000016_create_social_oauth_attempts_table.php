<?php

use App\Modules\SocialAccounts\Enums\SocialPlatform;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_oauth_attempts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->enum('platform', array_map(
                static fn (SocialPlatform $platform): string => $platform->value,
                SocialPlatform::cases(),
            ));
            $table->text('state_hash')->unique();
            $table->text('pkce_verifier')->nullable();
            $table->timestampTz('expires_at');
            $table->timestampTz('consumed_at')->nullable();
            $table->text('return_url');
            $table->timestampsTz();

            $table->index('workspace_id');
            $table->index('user_id');
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_oauth_attempts');
    }
};
