<?php

namespace App\Modules\Assistant\Models;

use Database\Factories\AssistantConversationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One user's conversation with the assistant in one workspace. */
#[Fillable(['workspace_id', 'user_id', 'title', 'last_message_at'])]
class AssistantConversation extends Model
{
    /** @use HasFactory<AssistantConversationFactory> */
    use HasFactory, HasUuids;

    protected static function newFactory(): AssistantConversationFactory
    {
        return AssistantConversationFactory::new();
    }

    /** @return array{last_message_at: 'immutable_datetime'} */
    protected function casts(): array
    {
        return ['last_message_at' => 'immutable_datetime'];
    }

    /** @return HasMany<AssistantMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(AssistantMessage::class, 'conversation_id')
            ->orderBy('created_at')
            ->orderBy('id');
    }

    /** @return HasMany<AssistantPostProposal, $this> */
    public function proposals(): HasMany
    {
        return $this->hasMany(AssistantPostProposal::class, 'conversation_id')->orderBy('created_at');
    }
}
