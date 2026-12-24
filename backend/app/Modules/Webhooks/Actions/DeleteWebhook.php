<?php

namespace App\Modules\Webhooks\Actions;

use App\Modules\Webhooks\Models\Webhook;
use App\Modules\Workspaces\Models\Workspace;

/** Deletes a webhook endpoint and its delivery history. */
class DeleteWebhook
{
    public function execute(Workspace $workspace, string $webhookId): void
    {
        Webhook::query()
            ->where('workspace_id', $workspace->id)
            ->whereKey($webhookId)
            ->firstOrFail()
            ->delete();
    }
}
