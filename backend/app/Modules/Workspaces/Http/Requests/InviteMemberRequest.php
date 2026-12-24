<?php

namespace App\Modules\Workspaces\Http\Requests;

use App\Modules\Workspaces\Enums\WorkspacePermission;
use App\Modules\Workspaces\Enums\WorkspaceRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class InviteMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('permission', [$this->route('workspace'), WorkspacePermission::InviteMember]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', Rule::enum(WorkspaceRole::class)->except([WorkspaceRole::Owner])],
        ];
    }
}
