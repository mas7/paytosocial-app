<?php

namespace App\Modules\Publishing\Actions;

use App\Modules\Billing\Queries\SubscriptionAccess;
use App\Modules\Publishing\Models\Post;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Facades\DB;

/**
 * Publishes a post now to every target that has not been delivered yet, or
 * retries only the given failed targets.
 *
 * It requires that the workspace can reach social platforms, then locks the
 * post and starts publishing it (see StartPublishing). Publishing a
 * published post is a no-op.
 */
class PublishPost
{
    public function __construct(
        private SubscriptionAccess $subscriptionAccess,
        private StartPublishing $startPublishing,
    ) {}

    /** @param list<string>|null $targetIds */
    public function execute(Workspace $workspace, string $postId, ?array $targetIds = null): Post
    {
        $this->subscriptionAccess->ensureCanReachPlatforms($workspace);

        DB::transaction(function () use ($workspace, $postId, $targetIds): void {
            $post = Post::query()
                ->where('workspace_id', $workspace->id)
                ->whereKey($postId)
                ->lockForUpdate()
                ->firstOrFail();

            $this->startPublishing->execute($post, $targetIds);
        });

        return Post::query()
            ->whereKey($postId)
            ->with('targets')
            ->firstOrFail();
    }
}
