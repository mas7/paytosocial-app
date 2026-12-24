<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('internal_audit_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('actor_id')->index();
            $table->string('capability');
            $table->string('target_type')->nullable();
            $table->string('target_id')->nullable();
            $table->string('request_id')->nullable()->index();
            $table->jsonb('before')->default('{}');
            $table->jsonb('after')->default('{}');
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['capability', 'created_at']);
            $table->index(['target_type', 'target_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('internal_audit_logs');
    }
};
