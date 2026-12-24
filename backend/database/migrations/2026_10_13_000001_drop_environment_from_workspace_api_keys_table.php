<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Every API key is a live `ptsl_live_` key; test keys published for real and were removed. */
    public function up(): void
    {
        Schema::table('workspace_api_keys', function (Blueprint $table): void {
            $table->dropColumn('environment');
        });
    }

    public function down(): void
    {
        Schema::table('workspace_api_keys', function (Blueprint $table): void {
            $table->enum('environment', ['live', 'test'])->default('live');
        });
    }
};
