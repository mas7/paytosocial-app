<?php

namespace App\Modules\Media\Http\Requests;

use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Identity\Models\User;
use App\Modules\Media\Policies\MediaPolicy;
use App\Modules\Workspaces\Enums\WorkspacePermission;
use App\Modules\Workspaces\Models\Workspace;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use LogicException;

class UploadMediaRequest extends FormRequest
{
    public function authorize(): bool
    {
        $principalType = $this->attributes->get('principal_type');
        $apiKey = $this->attributes->get('api_key');
        $workspace = $this->attributes->get('workspace');
        $user = $this->user();

        if ($principalType === 'api_key') {
            return $apiKey instanceof WorkspaceApiKey
                && ! $user instanceof User
                && $workspace instanceof Workspace
                && $workspace->id === $apiKey->workspace_id
                && app(MediaPolicy::class)->upload($apiKey);
        }

        if ($principalType !== null || $apiKey !== null) {
            return false;
        }

        return $user instanceof User
            && $workspace instanceof Workspace
            && Gate::forUser($user)->allows('permission', [$workspace, WorkspacePermission::CreatePost]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'files.*' => [
                'required',
                'file',
                'max:51200',
                'mimetypes:image/jpeg,image/png,image/gif,image/webp,video/mp4,video/quicktime,video/x-msvideo,video/avi,video/msvideo,video/webm,video/x-matroska',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value instanceof UploadedFile && $value->getSize() === 0) {
                        $fail("The {$attribute} field must not be empty.");
                    }
                },
            ],
        ];
    }

    /** @return list<UploadedFile> */
    public function mediaFiles(): array
    {
        $files = $this->file('files');

        return is_array($files) ? array_values($files) : [];
    }

    public function apiKey(): WorkspaceApiKey
    {
        $apiKey = $this->attributes->get('api_key');

        return $apiKey instanceof WorkspaceApiKey
            ? $apiKey
            : throw new LogicException('API key authorization has not run.');
    }
}
