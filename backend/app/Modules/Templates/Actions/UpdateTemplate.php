<?php

namespace App\Modules\Templates\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Templates\Models\PostTemplate;
use Illuminate\Support\Facades\Gate;

class UpdateTemplate
{
    /** @param array<string, mixed> $values */
    public function execute(User $actor, PostTemplate $template, array $values): PostTemplate
    {
        Gate::forUser($actor)->authorize('update', $template);
        $template->update($values);

        return $template->refresh();
    }
}
