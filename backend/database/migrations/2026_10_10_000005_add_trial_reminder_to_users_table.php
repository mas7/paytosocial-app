<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The last trial reminder sent, so each one goes out once. */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('trial_reminder', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('trial_reminder');
        });
    }
};
