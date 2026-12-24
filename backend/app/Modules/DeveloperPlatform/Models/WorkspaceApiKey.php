<?php

namespace App\Modules\DeveloperPlatform\Models;

use App\Modules\DeveloperPlatform\Enums\ApiScope;
use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Workspace;
use Database\Factories\WorkspaceApiKeyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['workspace_id', 'created_by', 'name', 'key_hash', 'key_prefix', 'scopes', 'status', 'expires_at', 'last_used_at', 'ip_whitelist'])]
#[Hidden(['key_hash'])]
class WorkspaceApiKey extends Model
{
    /** @use HasFactory<WorkspaceApiKeyFactory> */
    use HasFactory, HasUuids;

    protected static function newFactory(): WorkspaceApiKeyFactory
    {
        return WorkspaceApiKeyFactory::new();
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

    public function hasScope(ApiScope $scope): bool
    {
        return in_array(ApiScope::Admin->value, $this->scopes, true)
            || in_array($scope->value, $this->scopes, true);
    }

    /** @return array{scopes: 'array', expires_at: 'immutable_datetime', last_used_at: 'immutable_datetime', ip_whitelist: 'array'} */
    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'expires_at' => 'immutable_datetime',
            'last_used_at' => 'immutable_datetime',
            'ip_whitelist' => 'array',
        ];
    }
}
