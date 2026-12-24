<?php

namespace App\Modules\Publishing\Http\Requests;

use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Enums\WorkspacePermission;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use LogicException;

class ResolvePublishingTargetRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');

        return $user instanceof User
            && $workspace instanceof Workspace
            && Gate::forUser($user)->allows('permission', [$workspace, WorkspacePermission::EditPost]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'outcome' => ['required', 'string', 'in:published,not_published'],
            'external_url' => ['nullable', 'url:https,http', 'max:2048'],
        ];
    }

    public function actor(): User
    {
        $user = $this->user();

        return $user instanceof User
            ? $user
            : throw new LogicException('Resolve authorization has not run.');
    }
}
