<?php

namespace App\Modules\Publishing\Actions;

use App\Exceptions\DomainException;
use App\Modules\Identity\Models\User;
use App\Modules\Publishing\Events\PostDeleted;
use App\Modules\Publishing\Models\Post;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Facades\DB;

class BulkDeletePosts
{
    /** @param list<string> $postIds */
    public function execute(User $actor, Workspace $workspace, array $postIds): int
    {
        return DB::transaction(function () use ($workspace, $postIds): int {
            $posts = Post::where('workspace_id', $workspace->id)
                ->whereIn('id', $postIds)
                ->lockForUpdate()
                ->get();

            if ($posts->count() !== count(array_unique($postIds))) {
                throw new DomainException('One or more posts were not found in this workspace.', 'not_found', 'POST_NOT_FOUND', 404);
            }

            foreach ($posts as $post) {
                if ($post->status->isImmutable()) {
                    throw new DomainException("Cannot delete a post with status [{$post->status->value}].");
                }
            }

            Post::whereIn('id', $postIds)->delete();

            $posts->each(fn (Post $post) => PostDeleted::dispatch($post->id, $post->workspace_id));

            return $posts->count();
        });
    }
}
