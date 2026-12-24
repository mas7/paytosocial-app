<?php

namespace App\Modules\Webhooks\Queries;

use App\Modules\Webhooks\Models\Webhook;
use App\Modules\Webhooks\Models\WebhookDelivery;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ListWebhookDeliveries
{
    /** @return LengthAwarePaginator<int, WebhookDelivery> */
    public function execute(Workspace $workspace, string $webhookId, int $limit): LengthAwarePaginator
    {
        $webhook = Webhook::query()
            ->where('workspace_id', $workspace->id)
            ->whereKey($webhookId)
            ->firstOrFail();

        return $webhook->deliveries()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($limit);
    }
}
