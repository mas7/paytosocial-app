<?php

namespace App\Modules\Assistant\Data;

use App\Modules\Assistant\Models\AssistantConversation;
use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Workspace;

/** Who the tools act for. The workspace always comes from the authorized request, never from the model. */
final class AssistantContext
{
    /** @var list<string> proposals drafted while answering the current message */
    public array $proposalIds = [];

    public function __construct(
        public readonly User $actor,
        public readonly Workspace $workspace,
        public readonly AssistantConversation $conversation,
    ) {}
}
