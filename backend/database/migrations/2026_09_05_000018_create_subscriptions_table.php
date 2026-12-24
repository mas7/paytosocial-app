<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type');
            $table->string('stripe_id')->unique();
            $table->string('stripe_status');
            $table->string('stripe_price')->nullable();
            $table->integer('quantity')->nullable();
            $table->timestampTz('trial_ends_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->timestampsTz();

            $table->index(['user_id', 'stripe_status']);
        });

        // One subscription per user and type that has not ended: a second
        // checkout can never leave the user with two live "default" plans.
        DB::statement("CREATE UNIQUE INDEX subscriptions_one_live_per_type ON subscriptions (user_id, type) WHERE stripe_status NOT IN ('canceled', 'incomplete_expired')");
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};
