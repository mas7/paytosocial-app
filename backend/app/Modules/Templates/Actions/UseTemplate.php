<?php

namespace App\Modules\Templates\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Templates\Models\PostTemplate;
use Illuminate\Support\Facades\Gate;

class UseTemplate
{
    public function execute(User $actor, PostTemplate $template): PostTemplate
    {
        Gate::forUser($actor)->authorize('useTemplate', $template);
        PostTemplate::whereKey($template->id)->increment('usage_count');

        return $template->refresh();
    }
}
