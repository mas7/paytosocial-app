<?php

namespace App\Modules\Publishing\Actions;

use App\Exceptions\DomainException;
use App\Modules\Identity\Models\User;
use App\Modules\Publishing\Events\PostScheduled;
use App\Modules\Publishing\Models\Post;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Facades\DB;

class BulkUpdatePosts
{
    /** @param list<string> $postIds @param array{status?: 'draft'|'scheduled', scheduled_for?: \DateTimeInterface|null} $updates */
    public function execute(User $actor, Workspace $workspace, array $postIds, array $updates): int
    {
        return DB::transaction(function () use ($workspace, $postIds, $updates): int {
            $posts = Post::where('workspace_id', $workspace->id)
                ->whereIn('id', $postIds)
                ->lockForUpdate()
                ->get();

            if ($posts->count() !== count(array_unique($postIds))) {
                throw new DomainException('One or more posts were not found in this workspace.', 'not_found', 'POST_NOT_FOUND', 404);
            }

            foreach ($posts as $post) {
                if ($post->status->isImmutable()) {
                    throw new DomainException("Cannot modify a post with status [{$post->status->value}].");
                }
                if (array_key_exists('scheduled_for', $updates)) {
                    $post->updateSchedule($updates['scheduled_for']);
                }
                if (($updates['status'] ?? null) === 'draft') {
                    $post->markAsDraft();
                } elseif (($updates['status'] ?? null) === 'scheduled') {
                    $post->markAsScheduled();
                }
                $post->save();

                if ($post->wasJustScheduled()) {
                    PostScheduled::dispatch($post);
                }
            }

            return $posts->count();
        });
    }
}
