<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Records which login an OAuth attempt reconnects (started from a channel's
 * Reconnect), so the callback can tell whether the same person signed in.
 * Null for a plain connect.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('social_oauth_attempts', function (Blueprint $table): void {
            $table->foreignUuid('reconnect_connection_id')->nullable()->after('provider')->constrained('social_connections')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('social_oauth_attempts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('reconnect_connection_id');
        });
    }
};
