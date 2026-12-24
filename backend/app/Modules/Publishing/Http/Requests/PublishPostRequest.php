<?php

namespace App\Modules\Publishing\Http\Requests;

use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Enums\WorkspacePermission;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PublishPostRequest extends FormRequest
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

    /**
     * `target_ids` narrows a retry to some of the post's failed targets; without it every
     * target that has not gone live is sent.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'target_ids' => ['sometimes', 'array', 'min:1', 'max:50'],
            'target_ids.*' => [
                'uuid',
                'distinct',
                Rule::exists('publishing_targets', 'id')
                    ->where('post_id', (string) $this->route('post'))
                    ->where('status', 'failed'),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['target_ids.*.exists' => 'Only this post\'s failed channels can be retried on their own.'];
    }

    /** @return list<string>|null */
    public function targetIds(): ?array
    {
        $ids = $this->validated('target_ids');

        return is_array($ids) ? array_values(array_map('strval', $ids)) : null;
    }
}
