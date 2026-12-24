<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Assistant conversations belong to one user in one workspace and are
     * kept until cleared. Post proposals are drafts the model suggested; a
     * post is only created when the user confirms one.
     */
    public function up(): void
    {
        Schema::create('assistant_conversations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->timestampTz('last_message_at')->nullable();
            $table->timestampsTz();

            $table->index(['workspace_id', 'user_id', 'last_message_at']);
        });

        Schema::create('assistant_messages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('conversation_id')->constrained('assistant_conversations')->cascadeOnDelete();
            $table->enum('role', ['user', 'assistant']);
            $table->text('content');
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['conversation_id', 'created_at']);
        });

        Schema::create('assistant_post_proposals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('conversation_id')->constrained('assistant_conversations')->cascadeOnDelete();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->text('content');
            $table->jsonb('social_account_ids');
            $table->timestampTz('scheduled_for')->nullable();
            $table->enum('status', ['pending', 'confirmed', 'discarded'])->default('pending');
            $table->foreignUuid('post_id')->nullable()->constrained()->nullOnDelete();
            $table->timestampTz('expires_at');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_post_proposals');
        Schema::dropIfExists('assistant_messages');
        Schema::dropIfExists('assistant_conversations');
    }
};
