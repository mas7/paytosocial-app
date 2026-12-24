<?php

namespace App\Modules\SocialAccounts\Http\Requests;

use App\Modules\Identity\Models\User;
use App\Modules\SocialAccounts\Enums\ChannelOptionName;
use App\Modules\Workspaces\Enums\WorkspacePermission;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use LogicException;

/** A channel's options feed the composer, so they need the create-post permission. Sections are listed for one board. */
class ChannelOptionsRequest extends FormRequest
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
            'board_id' => [Rule::requiredIf($this->optionName() === ChannelOptionName::Sections->value), 'string', 'max:64'],
        ];
    }

    public function workspace(): Workspace
    {
        $workspace = $this->route('workspace');

        return $workspace instanceof Workspace ? $workspace : throw new LogicException('Channel authorization has not run.');
    }

    public function channelId(): string
    {
        return (string) $this->route('channel');
    }

    public function optionName(): string
    {
        return (string) $this->route('name');
    }

    /** @return array<string, string> */
    public function params(): array
    {
        $boardId = $this->validated('board_id');

        return is_string($boardId) ? ['board_id' => $boardId] : [];
    }
}
