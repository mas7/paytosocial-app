<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_members', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('role', ['owner', 'admin', 'member', 'viewer']);
            $table->timestampTz('joined_at')->useCurrent();
            $table->timestampsTz();
            $table->unique(['workspace_id', 'user_id']);
            $table->index('user_id');
        });
        DB::statement("CREATE UNIQUE INDEX workspace_members_one_owner ON workspace_members (workspace_id) WHERE role = 'owner'");
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_members');
    }
};
