<?php

namespace App\Modules\Publishing\Queries;

use App\Modules\Publishing\Models\Post;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Queries\ListChannels;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class HomeDashboard
{
    public function __construct(private ListChannels $channels) {}

    /** @return array{summary: array{draft: int, scheduled: int, publishing: int, published: int, partially_published: int, failed: int}, upcoming: Collection<int, Post>, channels: EloquentCollection<int, Channel>} */
    public function execute(Workspace $workspace): array
    {
        $counts = Post::query()->where('workspace_id', $workspace->id)
            ->select('status', DB::raw('count(*) as aggregate'))
            ->groupBy('status')->pluck('aggregate', 'status');

        return [
            'summary' => collect(['draft', 'scheduled', 'publishing', 'published', 'partially_published', 'failed'])
                ->mapWithKeys(fn (string $status): array => [$status => (int) ($counts[$status] ?? 0)])->all(),
            'upcoming' => Post::query()->where('workspace_id', $workspace->id)
                ->whereIn('status', ['scheduled', 'publishing'])
                ->with('targets')
                ->orderByRaw('scheduled_for IS NULL')->orderBy('scheduled_for')->orderBy('id')->limit(10)->get(),
            'channels' => $this->channels->execute($workspace),
        ];
    }
}
