<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Records which browser started an OAuth attempt (the hash of its cookie), so
 * only that browser can finish it. Attempts from before this column have none
 * and are refused; they expire within ten minutes anyway.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('social_oauth_attempts', function (Blueprint $table): void {
            $table->char('browser_hash', 64)->nullable()->after('state_hash');
        });
    }

    public function down(): void
    {
        Schema::table('social_oauth_attempts', function (Blueprint $table): void {
            $table->dropColumn('browser_hash');
        });
    }
};
