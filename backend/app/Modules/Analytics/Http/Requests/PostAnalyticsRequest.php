<?php

namespace App\Modules\Analytics\Http\Requests;

use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use LogicException;

class PostAnalyticsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $key = $this->attributes->get('api_key');
        $workspace = $this->attributes->get('workspace');

        return $this->attributes->get('principal_type') === 'api_key'
            && $key instanceof WorkspaceApiKey
            && $workspace instanceof Workspace
            && $workspace->id === $key->workspace_id
            && ! ($this->user() instanceof User);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }

    public function workspace(): Workspace
    {
        $workspace = $this->attributes->get('workspace');

        return $workspace instanceof Workspace
            ? $workspace
            : throw new LogicException('Post analytics authorization has not run.');
    }

    public function postId(): string
    {
        return (string) $this->route('post');
    }
}
