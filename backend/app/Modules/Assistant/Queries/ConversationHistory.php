<?php

namespace App\Modules\Assistant\Queries;

use App\Modules\Assistant\Models\AssistantConversation;
use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Database\Eloquent\Collection;

/** The user's own conversations in a workspace; nobody else's are visible. */
class ConversationHistory
{
    /** @return Collection<int, AssistantConversation> */
    public function list(User $actor, Workspace $workspace): Collection
    {
        return AssistantConversation::query()
            ->where('workspace_id', $workspace->id)
            ->where('user_id', $actor->id)
            ->withCount('messages')
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get();
    }

    public function find(User $actor, Workspace $workspace, string $conversationId): AssistantConversation
    {
        return AssistantConversation::query()
            ->where('workspace_id', $workspace->id)
            ->where('user_id', $actor->id)
            ->whereKey($conversationId)
            ->with(['messages', 'proposals'])
            ->firstOrFail();
    }
}
