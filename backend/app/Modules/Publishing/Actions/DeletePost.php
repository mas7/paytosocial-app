<?php

namespace App\Modules\Publishing\Actions;

use App\Exceptions\DomainException;
use App\Modules\Publishing\Events\PostDeleted;
use App\Modules\Publishing\Models\Post;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Facades\DB;

class DeletePost
{
    public function execute(Workspace $workspace, string $postId): void
    {
        DB::transaction(function () use ($workspace, $postId): void {
            $post = Post::where('workspace_id', $workspace->id)
                ->whereKey($postId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($post->status->isImmutable()) {
                throw new DomainException("Cannot delete a post with status [{$post->status->value}].");
            }
            $post->delete();

            PostDeleted::dispatch($post->id, $post->workspace_id);
        });
    }
}
