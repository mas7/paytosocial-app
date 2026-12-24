<?php

namespace App\Modules\Templates\Queries;

use App\Modules\Templates\Models\PostTemplate;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Database\Eloquent\Collection;

class ListTemplates
{
    /** @return Collection<int, PostTemplate> */
    public function execute(Workspace $workspace, ?string $category, ?string $search): Collection
    {
        return PostTemplate::where('workspace_id', $workspace->id)
            ->when($category && $category !== 'all', fn ($query) => $query->where('category', $category))
            ->when($search, fn ($query) => $query->where(function ($query) use ($search): void {
                $escaped = str_replace(['!', '\\', '%', '_'], ['!!', '!\\', '!%', '!_'], mb_strtolower($search));
                $pattern = "%{$escaped}%";
                $query->whereRaw("lower(name) like ? escape '!'", [$pattern])
                    ->orWhereRaw("lower(coalesce(description, '')) like ? escape '!'", [$pattern])
                    ->orWhereRaw("lower(content) like ? escape '!'", [$pattern]);
            }))
            ->orderByDesc('created_at')->orderByDesc('id')->get();
    }
}
