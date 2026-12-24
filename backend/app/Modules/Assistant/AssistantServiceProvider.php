<?php

namespace App\Modules\Assistant;

use App\Modules\Assistant\Contracts\AiAssistant;
use App\Modules\Assistant\Integrations\Gemini\GeminiAssistant;
use Illuminate\Support\ServiceProvider;

class AssistantServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AiAssistant::class, GeminiAssistant::class);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/routes/api.php');
    }
}
