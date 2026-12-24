<?php

namespace App\Modules\Publishing\Actions;

use App\Modules\Publishing\Enums\PostStatus;
use App\Modules\Publishing\Models\Post;
use Illuminate\Support\Facades\DB;

/**
 * Starts publishing up to one batch of scheduled posts that are due.
 *
 * Due posts are claimed with FOR UPDATE SKIP LOCKED and leave the scheduled
 * status in the same transaction, so concurrent schedulers never claim the
 * same post and never wait on each other. Subscription access is checked
 * per target when it is delivered, so a post whose owner lost access fails
 * with SUBSCRIPTION_REQUIRED instead of going out late. Returns the number
 * of posts claimed.
 */
class QueueDuePosts
{
    public const BATCH_SIZE = 100;

    public function __construct(private StartPublishing $startPublishing) {}

    public function execute(): int
    {
        return DB::transaction(function (): int {
            $posts = Post::query()
                ->where('status', PostStatus::Scheduled)
                ->where('scheduled_for', '<=', now())
                ->orderBy('scheduled_for')
                ->limit(self::BATCH_SIZE)
                ->lock('for update skip locked')
                ->get();

            $posts->each(fn (Post $post) => $this->startPublishing->execute($post));

            return $posts->count();
        });
    }
}
