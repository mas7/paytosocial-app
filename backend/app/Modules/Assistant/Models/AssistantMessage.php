<?php

namespace App\Modules\Assistant\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** A user message or the assistant's final answer; tool steps are not stored. */
#[Fillable(['conversation_id', 'role', 'content'])]
class AssistantMessage extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    /** @return array{created_at: 'immutable_datetime'} */
    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }
}
