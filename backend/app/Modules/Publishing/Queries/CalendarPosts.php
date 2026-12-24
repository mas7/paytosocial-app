<?php

namespace App\Modules\Publishing\Queries;

use App\Modules\Publishing\Models\Post;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Collection;

class CalendarPosts
{
    /** @return Collection<int, Post> */
    public function execute(Workspace $workspace, ?string $from = null, ?string $to = null): Collection
    {
        return Post::query()
            ->where('workspace_id', $workspace->id)
            ->whereNotNull('scheduled_for')
            ->with('targets')
            ->when($from, fn ($query) => $query->where('scheduled_for', '>=', $from))
            ->when($to, fn ($query) => $query->where('scheduled_for', '<=', $to))
            ->orderBy('scheduled_for')->orderBy('id')
            ->get();
    }
}
