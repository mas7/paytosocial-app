<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Request IDs are "req_<uuid>" strings, not bare UUIDs. */
    public function up(): void
    {
        Schema::table('publishing_target_activities', function (Blueprint $table): void {
            $table->string('request_id', 64)->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE publishing_target_activities ALTER COLUMN request_id TYPE uuid USING replace(request_id, 'req_', '')::uuid");
    }
};
