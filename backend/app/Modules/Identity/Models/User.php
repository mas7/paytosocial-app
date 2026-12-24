<?php

namespace App\Modules\Identity\Models;

use App\Modules\Billing\Enums\TrialReminder;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail as MustVerifyEmailContract;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Cashier\Billable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'image', 'password'])]
#[Hidden(['password', 'remember_token', 'stripe_id', 'pm_type', 'pm_last_four', 'subscription_checkout_id'])]
class User extends Authenticatable implements MustVerifyEmailContract
{
    /** @use HasFactory<UserFactory> */
    use Billable, HasFactory, HasRoles, HasUuids, Notifiable;

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }

    /** @return array{email_verified_at: 'datetime', password: 'hashed', trial_ends_at: 'datetime', subscription_checkout_expires_at: 'datetime', trial_reminder: TrialReminder::class} */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'trial_ends_at' => 'datetime',
            'trial_reminder' => TrialReminder::class,
            'subscription_checkout_expires_at' => 'datetime',
        ];
    }

    public function setEmailAttribute(string $email): void
    {
        $this->attributes['email'] = Str::lower(trim($email));
    }

    /** @return HasOne<UserPreference, $this> */
    public function preference(): HasOne
    {
        return $this->hasOne(UserPreference::class);
    }

    /** Failed posts and account problems are emailed unless the user turned email notifications off. */
    public function wantsEmailNotifications(): bool
    {
        $emailNotifications = $this->preference()->value('email_notifications');

        return $emailNotifications === null || (bool) $emailNotifications;
    }
}
