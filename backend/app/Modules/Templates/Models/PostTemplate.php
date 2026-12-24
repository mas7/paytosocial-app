<?php

namespace App\Modules\Templates\Models;

use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Workspace;
use Database\Factories\PostTemplateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['workspace_id', 'created_by', 'name', 'description', 'content', 'media_placeholders', 'category', 'platforms', 'tags', 'usage_count'])]
class PostTemplate extends Model
{
    /** @use HasFactory<PostTemplateFactory> */
    use HasFactory, HasUuids;

    protected static function newFactory(): PostTemplateFactory
    {
        return PostTemplateFactory::new();
    }

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return array{platforms: 'array', tags: 'array', media_placeholders: 'integer', usage_count: 'integer'} */
    protected function casts(): array
    {
        return [
            'platforms' => 'array',
            'tags' => 'array',
            'media_placeholders' => 'integer',
            'usage_count' => 'integer',
        ];
    }
}
