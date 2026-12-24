<?php

namespace App\Modules\Identity\Listeners;

use Illuminate\Auth\Events\Login;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;

class StorePasswordHashInSession
{
    public function handle(Login $event): void
    {
        $guard = Auth::guard($event->guard);

        if (! $guard instanceof SessionGuard) {
            return;
        }

        Session::put(
            "password_hash_{$event->guard}",
            $guard->hashPasswordForCookie($event->user->getAuthPassword()),
        );
    }
}
