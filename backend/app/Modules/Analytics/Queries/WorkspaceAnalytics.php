<?php

namespace App\Modules\Analytics\Queries;

use App\Modules\Publishing\Models\Post;
use App\Modules\Workspaces\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

class WorkspaceAnalytics
{
    /**
     * @param  array{period: string, from: CarbonImmutable, to: CarbonImmutable, timezone: string}  $range
     * @return array{
     *     workspace_id: string,
     *     period: string,
     *     overview: array{total_posts: int, published_posts: int, scheduled_posts: int, failed_posts: int, draft_posts: int},
     *     platforms: list<array{platform: string, total_posts: int, published_posts: int, success_rate: float}>,
     *     timeline: array{posts_by_day: list<array{date: string, count: int, published: int, failed: int}>},
     *     performance: array{average_publish_time: float|null, total_failures: int, retry_rate: float|null}
     * }
     */
    public function execute(Workspace $workspace, array $range): array
    {
        $from = $range['from']->utc();
        $to = $range['to']->utc();

        $overview = $this->posts($workspace, $from, $to)
            ->selectRaw('COUNT(*) AS total_posts')
            ->selectRaw("SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) AS published_posts")
            ->selectRaw("SUM(CASE WHEN status = 'scheduled' THEN 1 ELSE 0 END) AS scheduled_posts")
            ->selectRaw("SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed_posts")
            ->selectRaw("SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) AS draft_posts")
            ->first();

        // Each post counts once per account it targets, with that target's own outcome.
        $platforms = $this->posts($workspace, $from, $to)
            ->join('publishing_targets', 'publishing_targets.post_id', '=', 'posts.id')
            ->select('publishing_targets.platform')
            ->selectRaw('COUNT(publishing_targets.id) AS total_posts')
            ->selectRaw("SUM(CASE WHEN publishing_targets.status = 'published' THEN 1 ELSE 0 END) AS published_posts")
            ->groupBy('publishing_targets.platform')
            ->orderBy('publishing_targets.platform')
            ->get()
            ->map(function (object $row): array {
                $total = (int) $row->total_posts;
                $published = (int) $row->published_posts;

                return [
                    'platform' => (string) $row->platform,
                    'total_posts' => $total,
                    'published_posts' => $published,
                    'success_rate' => $total > 0 ? round($published / $total * 100, 2) : 0.0,
                ];
            })->values()->all();

        $timelineRows = $this->posts($workspace, $from, $to)
            ->selectRaw('DATE(created_at AT TIME ZONE ?) AS day', [$range['timezone']])
            ->selectRaw('COUNT(*) AS count')
            ->selectRaw("SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) AS published")
            ->selectRaw("SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed")
            ->groupBy('day')
            ->orderBy('day')
            ->get()
            ->keyBy('day');

        $postsByDay = [];
        $day = $range['from']->startOfDay();
        $lastDay = $range['to']->startOfDay();
        while ($day->lte($lastDay)) {
            $key = $day->toDateString();
            $row = $timelineRows->get($key);
            $postsByDay[] = [
                'date' => $key,
                'count' => (int) ($row->count ?? 0),
                'published' => (int) ($row->published ?? 0),
                'failed' => (int) ($row->failed ?? 0),
            ];
            $day = $day->addDay();
        }

        $performance = $this->posts($workspace, $from, $to)
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->selectRaw('AVG(EXTRACT(EPOCH FROM (published_at - COALESCE(scheduled_for, created_at)))) AS average_publish_time')
            ->first();

        $total = (int) ($overview->total_posts ?? 0);
        $failed = (int) ($overview->failed_posts ?? 0);

        return [
            'workspace_id' => $workspace->id,
            'period' => $range['period'],
            'overview' => [
                'total_posts' => $total,
                'published_posts' => (int) ($overview->published_posts ?? 0),
                'scheduled_posts' => (int) ($overview->scheduled_posts ?? 0),
                'failed_posts' => $failed,
                'draft_posts' => (int) ($overview->draft_posts ?? 0),
            ],
            'platforms' => $platforms,
            'timeline' => ['posts_by_day' => $postsByDay],
            'performance' => [
                'average_publish_time' => $performance?->average_publish_time === null
                    ? null
                    : (float) $performance->average_publish_time,
                'total_failures' => $failed,
                'retry_rate' => null,
            ],
        ];
    }

    private function posts(Workspace $workspace, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return Post::query()
            ->forWorkspace($workspace->id)
            ->createdBetween($from, $to)
            ->toBase();
    }
}
