<?php

namespace App\Modules\Publishing\Queries;

use App\Modules\Publishing\Http\Requests\ListPostsRequest;
use App\Modules\Publishing\Models\Post;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;

class ListPosts
{
    /** @return LengthAwarePaginator<int, Post> */
    public function execute(Workspace $workspace, ListPostsRequest $request): LengthAwarePaginator
    {
        $query = QueryBuilder::for(Post::class, $request);
        $query->where('workspace_id', $workspace->id);
        $query->with('targets');
        $query->allowedFilters(
            AllowedFilter::exact('status'),
            AllowedFilter::callback('channel_id', function (Builder $query, mixed $value): void {
                $query->whereHas('targets', fn (Builder $targets) => $targets->where('channel_id', $value));
            }),
            AllowedFilter::callback('from', function (Builder $query, mixed $value): void {
                $query->where(fn (Builder $query) => $query
                    ->where('scheduled_for', '>=', $value)
                    ->orWhere('created_at', '>=', $value));
            }),
            AllowedFilter::callback('to', function (Builder $query, mixed $value): void {
                $query->where(fn (Builder $query) => $query
                    ->where('scheduled_for', '<=', $value)
                    ->orWhere('created_at', '<=', $value));
            }),
        );
        $query->allowedSorts(
            AllowedSort::field('created_at'),
            AllowedSort::field('updated_at'),
            AllowedSort::field('scheduled_for'),
        );
        $query->defaultSort('-created_at');

        $sort = (string) $request->input('sort', '-created_at');
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';

        $query->orderBy('id', $direction);

        return $query->paginate($request->limit());
    }
}
