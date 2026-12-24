<?php

namespace App\Modules\Publishing\Http\Requests;

use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Identity\Models\User;
use App\Modules\Publishing\Data\PostPayloadRules;
use App\Modules\Workspaces\Enums\WorkspacePermission;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use LogicException;

class CreatePostRequest extends FormRequest
{
    public function authorize(): bool
    {
        $principalType = $this->attributes->get('principal_type');
        $apiKey = $this->attributes->get('api_key');
        $workspace = $this->route('workspace');
        if (! $workspace instanceof Workspace) {
            $workspace = $this->attributes->get('workspace');
        }

        if ($principalType === 'api_key') {
            return $apiKey instanceof WorkspaceApiKey
                && $apiKey->creator instanceof User
                && $workspace instanceof Workspace
                && $workspace->id === $apiKey->workspace_id
                && ! ($this->user() instanceof User);
        }

        if ($principalType !== null || $apiKey !== null) {
            return false;
        }

        $user = $this->user();

        return $user instanceof User
            && $workspace instanceof Workspace
            && Gate::forUser($user)->allows('permission', [$workspace, WorkspacePermission::CreatePost]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return PostPayloadRules::create();
    }

    /** @return array<string, mixed> */
    public function postAttributes(): array
    {
        $attributes = $this->validated();
        if (is_string($attributes['scheduled_for'] ?? null)) {
            $attributes['scheduled_for'] = new \DateTimeImmutable($attributes['scheduled_for']);
        }

        return $attributes;
    }

    public function actor(): User
    {
        $user = $this->user();
        if ($user instanceof User) {
            return $user;
        }

        $apiKey = $this->attributes->get('api_key');

        return $apiKey instanceof WorkspaceApiKey && $apiKey->creator instanceof User
            ? $apiKey->creator
            : throw new LogicException('Post authorization has not run.');
    }
}
