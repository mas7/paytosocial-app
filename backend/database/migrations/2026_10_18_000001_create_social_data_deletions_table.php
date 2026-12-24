<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Receipts for data deletion requests from a platform (Meta sends them when someone asks a
 * Threads app to delete their data). Only the confirmation code is kept, never who asked.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_data_deletions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('provider');
            $table->string('confirmation_code')->unique();
            $table->timestampTz('completed_at');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_data_deletions');
    }
};
