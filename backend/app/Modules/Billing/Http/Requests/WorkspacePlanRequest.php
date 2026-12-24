<?php

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** Any member may see which plan covers the workspace; the workspace middleware has checked membership. */
class WorkspacePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');

        return $user instanceof User
            && $workspace instanceof Workspace
            && Gate::forUser($user)->allows('view', $workspace);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
