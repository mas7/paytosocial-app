<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_api_keys', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 100);
            $table->string('key_hash', 64)->unique();
            $table->string('key_prefix', 8);
            $table->jsonb('scopes');
            $table->enum('environment', ['live', 'test']);
            $table->enum('status', ['active', 'revoked', 'expired'])->default('active');
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('last_used_at')->nullable();
            $table->jsonb('ip_whitelist')->nullable();
            $table->timestampsTz();

            $table->unique(['workspace_id', 'name']);
            $table->index('created_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_api_keys');
    }
};
