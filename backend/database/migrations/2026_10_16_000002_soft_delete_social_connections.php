<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A removed login stays as a tombstone with no token, so the same remote
 * user connecting again restores it (and lets its channels be restored with
 * their history). Rolling back deletes the tombstones: their tokens are
 * already gone, and access_token becomes required again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('social_connections', function (Blueprint $table): void {
            $table->softDeletesTz();
            $table->text('access_token')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('social_connections')->whereNotNull('deleted_at')->delete();

        Schema::table('social_connections', function (Blueprint $table): void {
            $table->text('access_token')->nullable(false)->change();
            $table->dropSoftDeletesTz();
        });
    }
};
