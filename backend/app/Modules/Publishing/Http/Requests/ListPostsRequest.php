<?php

namespace App\Modules\Publishing\Http\Requests;

use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Identity\Models\User;
use App\Modules\Publishing\Enums\PostStatus;
use App\Modules\Publishing\Models\Post;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ListPostsRequest extends FormRequest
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
            && Gate::forUser($user)->allows('viewAny', [Post::class, $workspace]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'sort' => ['sometimes', 'regex:/^-?(created_at|updated_at|scheduled_for)$/'],
            'filter' => ['sometimes', 'array'],
            'filter.status' => ['sometimes', Rule::enum(PostStatus::class)],
            'filter.channel_id' => ['sometimes', 'uuid'],
            'filter.from' => ['sometimes', 'date'],
            'filter.to' => ['sometimes', 'date'],
        ];
    }

    public function limit(): int
    {
        return (int) $this->validated('limit', 20);
    }
}
