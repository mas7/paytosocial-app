<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Staff on/off switches per social platform; a platform without a row is switched on. */
    public function up(): void
    {
        Schema::create('platform_settings', function (Blueprint $table): void {
            $table->string('platform', 32)->primary();
            $table->boolean('enabled')->default(true);
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_settings');
    }
};
