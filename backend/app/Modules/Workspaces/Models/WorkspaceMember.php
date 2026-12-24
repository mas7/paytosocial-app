<?php

namespace App\Modules\Workspaces\Models;

use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Enums\WorkspaceRole;
use Database\Factories\WorkspaceMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['workspace_id', 'user_id', 'role', 'invited_by', 'joined_at'])]
class WorkspaceMember extends Model
{
    /** @use HasFactory<WorkspaceMemberFactory> */
    use HasFactory, HasUuids;

    protected static function newFactory(): WorkspaceMemberFactory
    {
        return WorkspaceMemberFactory::new();
    }

    /** @return array{role: WorkspaceRole::class, joined_at: 'datetime'} */
    protected function casts(): array
    {
        return ['role' => WorkspaceRole::class, 'joined_at' => 'datetime'];
    }

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
