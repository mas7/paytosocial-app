<?php

namespace App\Modules\SocialAccounts\Models;

use App\Modules\SocialAccounts\Enums\ConnectionProvider;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** The receipt for one data deletion request: its confirmation code and when it was done, never who asked. */
#[Fillable(['provider', 'confirmation_code', 'completed_at'])]
class SocialDataDeletion extends Model
{
    use HasUuids;

    /** @return array{provider: ConnectionProvider::class, completed_at: 'immutable_datetime'} */
    protected function casts(): array
    {
        return [
            'provider' => ConnectionProvider::class,
            'completed_at' => 'immutable_datetime',
        ];
    }
}
