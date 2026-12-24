<?php

namespace App\Modules\Assistant\Actions;

use App\Modules\Assistant\Models\AssistantConversation;
use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Workspace;

/** Deletes one of the user's conversations with its messages and drafts. */
class ClearConversation
{
    public function execute(User $actor, Workspace $workspace, string $conversationId): void
    {
        AssistantConversation::query()
            ->where('workspace_id', $workspace->id)
            ->where('user_id', $actor->id)
            ->whereKey($conversationId)
            ->firstOrFail()
            ->delete();
    }
}
