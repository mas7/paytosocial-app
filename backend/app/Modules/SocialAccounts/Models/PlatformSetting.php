<?php

namespace App\Modules\SocialAccounts\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** A staff switch for one social platform. A platform without a row is switched on. */
#[Fillable(['platform', 'enabled', 'updated_by'])]
class PlatformSetting extends Model
{
    protected $primaryKey = 'platform';

    protected $keyType = 'string';

    public $incrementing = false;

    /** @return array{enabled: 'boolean'} */
    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }
}
