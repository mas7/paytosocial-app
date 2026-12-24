<?php

namespace App\Modules\PlatformAccess\Queries;

use App\Modules\Identity\Models\User;
use Illuminate\Contracts\Session\Session;

/**
 * The platform admin behind an impersonated session. Starting impersonation
 * stores the admin's id under SESSION_KEY and a fingerprint of their current
 * password under FINGERPRINT_KEY; stopping removes both. The fingerprint ties
 * the impersonation to the admin's credentials, so rotating their password
 * ends it.
 */
class SessionImpersonator
{
    public const SESSION_KEY = 'impersonator_id';

    public const FINGERPRINT_KEY = 'impersonator_password_hash';

    public function isImpersonating(Session $session): bool
    {
        return $this->id($session) !== null;
    }

    public function id(Session $session): ?string
    {
        $id = $session->get(self::SESSION_KEY);

        return is_string($id) ? $id : null;
    }

    public function storedFingerprint(Session $session): ?string
    {
        $fingerprint = $session->get(self::FINGERPRINT_KEY);

        return is_string($fingerprint) ? $fingerprint : null;
    }

    /** The admin as stored in the session, whether or not their credentials still match. */
    public function execute(Session $session): ?User
    {
        $id = $this->id($session);

        return $id === null ? null : User::query()->find($id);
    }

    /** The admin, only while the account exists and its password is the one impersonation started with. */
    public function verified(Session $session): ?User
    {
        $admin = $this->execute($session);

        return $this->matches($admin, $this->storedFingerprint($session)) ? $admin : null;
    }

    /** A keyed hash of the admin's password hash; never the hash itself. */
    public function fingerprint(User $admin): string
    {
        return hash_hmac('sha256', (string) $admin->getAuthPassword(), (string) config('app.key'));
    }

    public function matches(?User $admin, ?string $fingerprint): bool
    {
        return $admin !== null
            && $fingerprint !== null
            && hash_equals($this->fingerprint($admin), $fingerprint);
    }
}
