<?php

namespace App\Modules\SocialAccounts\Http\Requests;

use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Identity\Models\User;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use LogicException;

/**
 * Every member reads the dashboard list (workspace in the path); an API key
 * reads its own workspace's list (its scope is checked by the route's
 * api.scope middleware).
 */
class ListChannelsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $workspace = $this->channelWorkspace();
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
            && Gate::forUser($user)->allows('viewAny', [Channel::class, $workspace]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }

    public function workspace(): Workspace
    {
        $workspace = $this->channelWorkspace();

        return $workspace instanceof Workspace ? $workspace : throw new LogicException('Channel authorization has not run.');
    }

    private function channelWorkspace(): mixed
    {
        $workspace = $this->route('workspace');

        return $workspace instanceof Workspace ? $workspace : $this->attributes->get('workspace');
    }
}
