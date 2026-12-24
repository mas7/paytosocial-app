<?php

namespace App\Providers;

use App\Logging\RedactingFailedJobProvider;
use App\Logging\SensitiveDataRedactor;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Queue\Failed\FailedJobProviderInterface;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->extend('queue.failer', fn (FailedJobProviderInterface $failer, Application $app): FailedJobProviderInterface => new RedactingFailedJobProvider($failer, $app->make(SensitiveDataRedactor::class)));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
