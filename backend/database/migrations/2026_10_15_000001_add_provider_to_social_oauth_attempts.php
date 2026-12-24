<?php

use App\Modules\SocialAccounts\Enums\ConnectionProvider;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Records the login route an OAuth attempt goes through, so the callback
 * (one URL for both Instagram routes) knows whether to finish Facebook Login
 * or Instagram Login. Null means the platform's default route.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('social_oauth_attempts', function (Blueprint $table): void {
            $table->enum('provider', array_column(ConnectionProvider::cases(), 'value'))->nullable()->after('platform');
        });
    }

    public function down(): void
    {
        Schema::table('social_oauth_attempts', function (Blueprint $table): void {
            $table->dropColumn('provider');
        });
    }
};
