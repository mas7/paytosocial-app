<?php

namespace App\Modules\Publishing\Actions;

use App\Exceptions\DomainException;
use App\Modules\Identity\Models\User;
use App\Modules\Publishing\Data\PublishResult;
use App\Modules\Publishing\Enums\PublishingTargetActivityType;
use App\Modules\Publishing\Enums\PublishingTargetStatus;
use App\Modules\Publishing\Models\Post;
use App\Modules\Publishing\Models\PublishingTarget;
use App\Modules\Workspaces\Models\Workspace;

/**
 * Records a person's answer for a target whose outcome is unknown.
 *
 * "published" marks the target live (with an optional link to the post);
 * "not_published" marks it failed so the post can be published again. Only
 * targets awaiting reconciliation can be resolved. Returns the post with its
 * targets.
 */
class ResolvePublishingTarget
{
    public function __construct(private SavePublishingOutcome $saveOutcome) {}

    public function execute(User $actor, Workspace $workspace, string $targetId, string $outcome, ?string $externalUrl = null): Post
    {
        $target = PublishingTarget::query()
            ->where('workspace_id', $workspace->id)
            ->whereKey($targetId)
            ->firstOrFail();

        $resolved = $this->saveOutcome->execute(
            $target->id,
            [PublishingTargetStatus::ReconciliationRequired],
            fn (PublishingTarget $target) => $outcome === 'published'
                ? $target->markPublished(new PublishResult($target->external_post_id, $externalUrl))
                : $target->markFailed('RESOLVED_NOT_PUBLISHED', 'A workspace member confirmed the post did not go live.'),
            PublishingTargetActivityType::Resolved,
            ['outcome' => $outcome, 'resolved_by' => $actor->id],
        );

        if ($resolved === null) {
            throw new DomainException('Only targets with an unknown outcome can be resolved.', 'conflict_error', 'TARGET_NOT_AWAITING_RESOLUTION');
        }

        return Post::query()
            ->whereKey($target->post_id)
            ->with('targets')
            ->firstOrFail();
    }
}
