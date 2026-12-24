<?php

namespace App\Modules\Publishing\Http\Requests;

use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Identity\Models\User;
use App\Modules\Publishing\Data\PostPayloadRules;
use App\Modules\Workspaces\Enums\WorkspacePermission;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use LogicException;

class BulkUpdatePostsRequest extends FormRequest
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
            && Gate::forUser($user)->allows('permission', [$workspace, WorkspacePermission::EditPost]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return PostPayloadRules::bulkUpdate();
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $updates = $this->input('updates');
            if (is_array($updates) && ! array_key_exists('status', $updates) && ! array_key_exists('scheduled_for', $updates)) {
                $validator->errors()->add('updates', 'At least one update field is required.');
            }
        });
    }

    /** @return array{post_ids: list<string>, updates: array<string, mixed>} */
    public function postUpdates(): array
    {
        $data = $this->validated();
        if (is_string($data['updates']['scheduled_for'] ?? null)) {
            $data['updates']['scheduled_for'] = new \DateTimeImmutable($data['updates']['scheduled_for']);
        }

        return $data;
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
            : throw new LogicException('Bulk post authorization has not run.');
    }
}
