<?php

namespace App\Modules\Publishing\Models;

use App\Modules\Publishing\Enums\PublishingTargetActivityType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Append-only record of one lifecycle step or provider attempt of a publishing target. */
#[Fillable(['publishing_target_id', 'type', 'attempt', 'request_id', 'details'])]
class PublishingTargetActivity extends Model
{
    public const UPDATED_AT = null;

    /** @return array{type: PublishingTargetActivityType::class, attempt: 'integer', created_at: 'immutable_datetime'} */
    protected function casts(): array
    {
        return [
            'type' => PublishingTargetActivityType::class,
            'attempt' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return Attribute<array<string, mixed>, array<string, mixed>> */
    protected function details(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): array => $value === null ? [] : (array) json_decode($value, true),
            set: fn (array $value): string => json_encode((object) $value, JSON_THROW_ON_ERROR),
        );
    }

    /** @return BelongsTo<PublishingTarget, $this> */
    public function target(): BelongsTo
    {
        return $this->belongsTo(PublishingTarget::class, 'publishing_target_id');
    }
}
