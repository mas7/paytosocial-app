<?php

namespace App\Modules\Workspaces\Models;

use Database\Factories\WorkspaceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['name', 'slug', 'settings'])]
class Workspace extends Model
{
    /** @use HasFactory<WorkspaceFactory> */
    use HasFactory, HasUuids;

    protected static function newFactory(): WorkspaceFactory
    {
        return WorkspaceFactory::new();
    }

    /** @return array{settings: 'object'} */
    protected function casts(): array
    {
        return ['settings' => 'object'];
    }

    /** @return HasMany<WorkspaceMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(WorkspaceMember::class);
    }

    /** @return HasMany<WorkspaceInvitation, $this> */
    public function invitations(): HasMany
    {
        return $this->hasMany(WorkspaceInvitation::class);
    }

    public function hasMemberOrPendingInvitation(string $email, ?string $exceptInvitationId = null): bool
    {
        $email = Str::lower(trim($email));

        return $this->members()->whereHas('user', fn ($query) => $query->whereRaw('lower(email) = ?', [$email]))->exists()
            || $this->invitations()->whereRaw('lower(email) = ?', [$email])
                ->where('status', 'pending')->whereNull('accepted_at')->where('expires_at', '>', now())
                ->when($exceptInvitationId, fn ($query) => $query->where('id', '!=', $exceptInvitationId))->exists();
    }
}
