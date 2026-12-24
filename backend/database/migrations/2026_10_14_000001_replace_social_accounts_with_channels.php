<?php

use App\Modules\SocialAccounts\Enums\ChannelKind;
use App\Modules\SocialAccounts\Enums\ChannelStatus;
use App\Modules\SocialAccounts\Enums\ConnectionProvider;
use App\Modules\SocialAccounts\Enums\ConnectionStatus;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Splits the login (social_connections) from the destination a post goes to
 * (channels, with channel_official for destinations backed by a login).
 * Pre-launch, so social_accounts and facebook_pages are replaced, not
 * migrated: existing publishing targets cannot be mapped and are deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_connections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('connected_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('provider', array_column(ConnectionProvider::cases(), 'value'));
            $table->string('remote_user_id');
            $table->string('name');
            $table->text('avatar_url')->nullable();
            $table->text('access_token');
            $table->text('refresh_token')->nullable();
            $table->timestampTz('access_token_expires_at')->nullable();
            $table->timestampTz('refresh_token_expires_at')->nullable();
            $table->enum('status', array_column(ConnectionStatus::cases(), 'value'))->default(ConnectionStatus::Active->value);
            $table->timestampsTz();

            $table->unique(['workspace_id', 'provider', 'remote_user_id']);
            $table->index(['status', 'access_token_expires_at']);
        });
        DB::statement("ALTER TABLE social_connections ADD COLUMN scopes text[] NOT NULL DEFAULT '{}'");

        Schema::create('channels', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->enum('platform', array_column(SocialPlatform::cases(), 'value'));
            $table->enum('kind', array_column(ChannelKind::cases(), 'value'));
            $table->string('name');
            $table->string('handle')->nullable();
            $table->text('avatar_url')->nullable();
            $table->enum('status', array_column(ChannelStatus::cases(), 'value'))->default(ChannelStatus::Active->value);
            $table->timestampTz('last_synced_at')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['workspace_id', 'created_at']);
        });

        Schema::create('channel_official', function (Blueprint $table): void {
            $table->foreignUuid('channel_id')->primary()->constrained('channels')->cascadeOnDelete();
            $table->foreignUuid('connection_id')->constrained('social_connections')->cascadeOnDelete();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->enum('platform', array_column(SocialPlatform::cases(), 'value'));
            $table->string('external_id');
            $table->text('access_token')->nullable();
            $table->timestampTz('token_expires_at')->nullable();
            $table->timestampsTz();

            $table->unique(['workspace_id', 'platform', 'external_id']);
            $table->index('connection_id');
        });

        DB::table('publishing_targets')->delete();

        Schema::table('publishing_targets', function (Blueprint $table): void {
            $table->dropUnique(['post_id', 'social_account_id']);
            $table->dropIndex(['social_account_id', 'published_at']);
            $table->dropConstrainedForeignId('social_account_id');
        });

        Schema::table('publishing_targets', function (Blueprint $table): void {
            $table->foreignUuid('channel_id')->constrained('channels')->cascadeOnDelete();

            $table->unique(['post_id', 'channel_id']);
            $table->index(['channel_id', 'published_at']);
        });

        Schema::table('assistant_post_proposals', function (Blueprint $table): void {
            $table->renameColumn('social_account_ids', 'channel_ids');
        });

        Schema::dropIfExists('facebook_pages');
        Schema::dropIfExists('social_accounts');
    }

    /** Restores the old tables empty: channels cannot be mapped back to accounts. */
    public function down(): void
    {
        (require __DIR__.'/2026_09_05_000010_create_social_accounts_table.php')->up();
        (require __DIR__.'/2026_09_05_000011_create_facebook_pages_table.php')->up();

        Schema::table('assistant_post_proposals', function (Blueprint $table): void {
            $table->renameColumn('channel_ids', 'social_account_ids');
        });

        DB::table('publishing_targets')->delete();

        Schema::table('publishing_targets', function (Blueprint $table): void {
            $table->dropUnique(['post_id', 'channel_id']);
            $table->dropIndex(['channel_id', 'published_at']);
            $table->dropConstrainedForeignId('channel_id');
        });

        Schema::table('publishing_targets', function (Blueprint $table): void {
            $table->foreignUuid('social_account_id')->constrained()->cascadeOnDelete();

            $table->unique(['post_id', 'social_account_id']);
            $table->index(['social_account_id', 'published_at']);
        });

        Schema::dropIfExists('channel_official');
        Schema::dropIfExists('channels');
        Schema::dropIfExists('social_connections');
    }
};
