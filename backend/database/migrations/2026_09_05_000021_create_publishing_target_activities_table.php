<?php

use App\Modules\Publishing\Enums\PublishingTargetActivityType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Append-only history of each publishing target's lifecycle and attempts.
        Schema::create('publishing_target_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('publishing_target_id')->constrained()->cascadeOnDelete();
            $table->enum('type', array_column(PublishingTargetActivityType::cases(), 'value'));
            $table->unsignedInteger('attempt');
            $table->uuid('request_id')->nullable();
            $table->jsonb('details')->default('{}');
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['publishing_target_id', 'id']);
        });
        DB::statement("ALTER TABLE publishing_target_activities ADD CONSTRAINT publishing_target_activities_details_object_check CHECK (jsonb_typeof(details) = 'object')");
    }

    public function down(): void
    {
        Schema::dropIfExists('publishing_target_activities');
    }
};
