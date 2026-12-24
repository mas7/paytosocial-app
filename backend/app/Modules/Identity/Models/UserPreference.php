<?php

namespace App\Modules\Identity\Models;

use Database\Factories\UserPreferenceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'timezone', 'date_format', 'email_notifications', 'post_reminders', 'weekly_reports'])]
class UserPreference extends Model
{
    /** @use HasFactory<UserPreferenceFactory> */
    use HasFactory;

    public $incrementing = false;

    protected $primaryKey = 'user_id';

    protected $keyType = 'string';

    protected static function newFactory(): UserPreferenceFactory
    {
        return UserPreferenceFactory::new();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array{email_notifications: 'boolean', post_reminders: 'boolean', weekly_reports: 'boolean'} */
    protected function casts(): array
    {
        return [
            'email_notifications' => 'boolean',
            'post_reminders' => 'boolean',
            'weekly_reports' => 'boolean',
        ];
    }
}
