<?php

namespace App\Modules\Media\Policies;

use App\Modules\DeveloperPlatform\Enums\ApiScope;
use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;

class MediaPolicy
{
    public function upload(WorkspaceApiKey $apiKey): bool
    {
        return $apiKey->hasScope(ApiScope::MediaWrite);
    }
}
