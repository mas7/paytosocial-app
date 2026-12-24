<?php

namespace App\Modules\Publishing\Http\Resources;

use Illuminate\Http\Resources\Json\ResourceCollection;

class PostCollection extends ResourceCollection
{
    public $collects = PostResource::class;

    /** @return array<string, mixed> */
    public function toArray($request): array
    {
        return [
            'posts' => PostResource::collection($this->collection),
            'pagination' => [
                'total' => $this->resource->total(),
                'page' => $this->resource->currentPage(),
                'limit' => $this->resource->perPage(),
                'total_pages' => $this->resource->lastPage(),
                'has_next_page' => $this->resource->hasMorePages(),
                'has_previous_page' => $this->resource->currentPage() > 1,
            ],
        ];
    }
}
