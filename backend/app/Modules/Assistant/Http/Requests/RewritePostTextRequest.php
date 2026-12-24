<?php

namespace App\Modules\Assistant\Http\Requests;

use App\Modules\Identity\Models\User;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\Workspaces\Enums\WorkspacePermission;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Composer help, so only people who can create posts may use it. */
class RewritePostTextRequest extends AssistantRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');

        return $user instanceof User
            && $workspace instanceof Workspace
            && Gate::forUser($user)->allows('permission', [$workspace, WorkspacePermission::CreatePost]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'instruction' => ['required', 'string', 'max:500'],
            'text' => ['present', 'nullable', 'string', 'max:10000'],
            'platforms' => ['sometimes', 'array', 'max:9'],
            'platforms.*' => ['string', Rule::enum(SocialPlatform::class)],
            'max_length' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:63206'],
        ];
    }

    /** @return list<SocialPlatform> */
    public function platforms(): array
    {
        return array_values(array_map(SocialPlatform::from(...), $this->validated('platforms', [])));
    }

    public function maxLength(): ?int
    {
        $maxLength = $this->validated('max_length');

        return is_int($maxLength) ? $maxLength : null;
    }
}
