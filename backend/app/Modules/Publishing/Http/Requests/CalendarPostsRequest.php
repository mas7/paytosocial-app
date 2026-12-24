<?php

namespace App\Modules\Publishing\Http\Requests;

use App\Modules\DeveloperPlatform\Models\WorkspaceApiKey;
use App\Modules\Identity\Models\User;
use App\Modules\Publishing\Models\Post;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class CalendarPostsRequest extends FormRequest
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
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date'],
        ];
    }

    /** @return array{from: string|null, to: string|null} */
    public function range(): array
    {
        $data = $this->validated();

        return [
            'from' => isset($data['from']) && is_string($data['from']) ? $data['from'] : null,
            'to' => isset($data['to']) && is_string($data['to']) ? $data['to'] : null,
        ];
    }
}
