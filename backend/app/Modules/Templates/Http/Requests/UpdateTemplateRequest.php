<?php

namespace App\Modules\Templates\Http\Requests;

use App\Modules\Identity\Models\User;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\Templates\Models\PostTemplate;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use LogicException;

class UpdateTemplateRequest extends FormRequest
{
    private ?PostTemplate $resolvedTemplate = null;

    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');
        $template = $this->route('template');

        if (! $workspace instanceof Workspace || ! is_string($template)) {
            return false;
        }

        $this->resolvedTemplate = PostTemplate::where('workspace_id', $workspace->id)
            ->whereKey($template)
            ->firstOrFail();

        return $user instanceof User
            && Gate::forUser($user)->allows('update', $this->resolvedTemplate);
    }

    public function resolvedTemplate(): PostTemplate
    {
        return $this->resolvedTemplate ?? throw new LogicException('Template authorization has not run.');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'content' => ['sometimes', 'string'],
            'media_placeholders' => ['sometimes', 'integer', 'between:0,10'],
            'category' => ['sometimes', 'string', Rule::in(['promotional', 'engagement', 'announcement', 'educational', 'other'])],
            'platforms' => ['sometimes', 'array'],
            'platforms.*' => ['required', 'string', 'distinct', Rule::enum(SocialPlatform::class)],
            'tags' => ['sometimes', 'array'],
            'tags.*' => ['required', 'string', 'max:100', 'distinct'],
        ];
    }
}
