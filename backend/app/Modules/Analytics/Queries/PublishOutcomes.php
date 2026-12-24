<?php

namespace App\Modules\Analytics\Queries;

use App\Modules\Publishing\Enums\PublishingTargetStatus;
use App\Modules\Publishing\Models\PublishingTarget;
use App\Modules\Workspaces\Models\Workspace;
use Carbon\CarbonImmutable;

/**
 * Every account outcome in a workspace within a time range: when a target
 * went live, or when it last failed. The dashboard groups them by day, hour,
 * and network in the viewer's time zone. Unknown outcomes are left out until
 * someone resolves them.
 */
class PublishOutcomes
{
    /** @return list<array{t: string, kind: string, platform: string}> */
    public function execute(Workspace $workspace, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $published = PublishingTarget::query()
            ->where('workspace_id', $workspace->id)
            ->where('status', PublishingTargetStatus::Published)
            ->whereBetween('published_at', [$from, $to])
            ->get(['platform', 'published_at'])
            ->map(fn (PublishingTarget $target): array => ['at' => $target->published_at, 'kind' => 'published', 'platform' => $target->platform->value]);

        $failed = PublishingTarget::query()
            ->where('workspace_id', $workspace->id)
            ->where('status', PublishingTargetStatus::Failed)
            ->whereBetween('last_activity_at', [$from, $to])
            ->get(['platform', 'last_activity_at'])
            ->map(fn (PublishingTarget $target): array => ['at' => $target->last_activity_at, 'kind' => 'failed', 'platform' => $target->platform->value]);

        return $published->concat($failed)
            ->sortBy(fn (array $event): int => $event['at']?->getTimestamp() ?? 0)
            ->map(fn (array $event): array => ['t' => (string) $event['at']?->toIso8601String(), 'kind' => $event['kind'], 'platform' => $event['platform']])
            ->values()
            ->all();
    }
}
