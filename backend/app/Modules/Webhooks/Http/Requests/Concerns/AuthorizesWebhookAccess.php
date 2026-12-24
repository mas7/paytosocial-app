<?php

namespace App\Modules\Webhooks\Http\Requests\Concerns;

use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Enums\WorkspacePermission;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Facades\Gate;
use LogicException;

/**
 * Webhooks belong to workspace settings: members need the edit-settings
 * permission (owners and admins); API keys need a webhooks scope, which the
 * route's api.scope middleware checks.
 */
trait AuthorizesWebhookAccess
{
    public function authorize(): bool
    {
        $workspace = $this->webhookWorkspace();
        $apiKey = $this->attributes->get('api_key');

        if ($this->attributes->get('principal_type') === 'api_key') {
            return $apiKey instanceof WorkspaceApiKey
                && $workspace instanceof Workspace
                && $workspace->id === $apiKey->workspace_id
                && ! ($this->user() instanceof User);
        }

        $user = $this->user();

        return $apiKey === null
            && $user instanceof User
            && $workspace instanceof Workspace
            && Gate::forUser($user)->allows('permission', [$workspace, WorkspacePermission::EditSettings]);
    }

    public function workspace(): Workspace
    {
        $workspace = $this->webhookWorkspace();

        return $workspace instanceof Workspace ? $workspace : throw new LogicException('Webhook authorization has not run.');
    }

    private function webhookWorkspace(): mixed
    {
        $workspace = $this->route('workspace');

        return $workspace instanceof Workspace ? $workspace : $this->attributes->get('workspace');
    }
}
