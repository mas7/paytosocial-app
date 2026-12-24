<?php

namespace App\Modules\Templates\Http\Requests;

use App\Modules\Identity\Models\User;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\Templates\Models\PostTemplate;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');

        return $user instanceof User
            && $workspace instanceof Workspace
            && Gate::forUser($user)->allows('create', [PostTemplate::class, $workspace]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'content' => ['required', 'string'],
            'media_placeholders' => ['sometimes', 'integer', 'between:0,10'],
            'category' => ['sometimes', 'string', Rule::in(['promotional', 'engagement', 'announcement', 'educational', 'other'])],
            'platforms' => ['sometimes', 'array'],
            'platforms.*' => ['required', 'string', 'distinct', Rule::enum(SocialPlatform::class)],
            'tags' => ['sometimes', 'array'],
            'tags.*' => ['required', 'string', 'max:100', 'distinct'],
        ];
    }
}
