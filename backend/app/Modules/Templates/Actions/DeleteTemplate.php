<?php

namespace App\Modules\Templates\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Templates\Models\PostTemplate;
use Illuminate\Support\Facades\Gate;

class DeleteTemplate
{
    public function execute(User $actor, PostTemplate $template): void
    {
        Gate::forUser($actor)->authorize('delete', $template);
        $template->delete();
    }
}
