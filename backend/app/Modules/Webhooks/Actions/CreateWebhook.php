<?php

namespace App\Modules\Webhooks\Actions;

use App\Exceptions\DomainException;
use App\Modules\Webhooks\Models\Webhook;
use App\Modules\Webhooks\Support\WebhookSignature;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Facades\DB;

/** Adds a webhook endpoint with a new signing secret, up to the per-workspace limit. */
class CreateWebhook
{
    /** @param list<string> $events */
    public function execute(Workspace $workspace, string $url, array $events): Webhook
    {
        return DB::transaction(function () use ($workspace, $url, $events): Webhook {
            Workspace::query()
                ->whereKey($workspace->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($this->hasReachedLimit($workspace)) {
                throw new DomainException('A workspace can have at most '.config('paytosocial.webhooks.max_per_workspace').' webhooks.', 'validation_error', 'WEBHOOK_LIMIT_REACHED', 422);
            }

            return Webhook::query()->create([
                'workspace_id' => $workspace->id,
                'url' => $url,
                'events' => $events,
                'secret' => WebhookSignature::generateSecret(),
            ])->refresh();
        });
    }

    private function hasReachedLimit(Workspace $workspace): bool
    {
        return Webhook::query()->where('workspace_id', $workspace->id)->count() >= (int) config('paytosocial.webhooks.max_per_workspace');
    }
}
