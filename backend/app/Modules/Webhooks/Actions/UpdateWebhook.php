<?php

namespace App\Modules\Webhooks\Actions;

use App\Modules\Webhooks\Enums\WebhookStatus;
use App\Modules\Webhooks\Models\Webhook;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Facades\DB;

/**
 * Changes a webhook's URL, events, or status. A new URL or turning the
 * endpoint back on starts with a clean failure count.
 */
class UpdateWebhook
{
    /** @param array{url?: string, events?: list<string>, status?: string} $changes */
    public function execute(Workspace $workspace, string $webhookId, array $changes): Webhook
    {
        return DB::transaction(function () use ($workspace, $webhookId, $changes): Webhook {
            $webhook = Webhook::query()
                ->where('workspace_id', $workspace->id)
                ->whereKey($webhookId)
                ->lockForUpdate()
                ->firstOrFail();

            $webhook->fill($changes);

            if ($this->startsOver($webhook)) {
                $webhook->failure_count = 0;
            }

            $webhook->save();

            return $webhook;
        });
    }

    private function startsOver(Webhook $webhook): bool
    {
        return $webhook->isDirty('url')
            || ($webhook->isDirty('status') && $webhook->status === WebhookStatus::Active);
    }
}
