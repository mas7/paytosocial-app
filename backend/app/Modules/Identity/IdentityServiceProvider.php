<?php

namespace App\Modules\Identity;

use App\Modules\Identity\Listeners\StorePasswordHashInSession;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class IdentityServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(Login::class, StorePasswordHashInSession::class);
        $this->loadRoutesFrom(__DIR__.'/routes/api.php');
    }
}
