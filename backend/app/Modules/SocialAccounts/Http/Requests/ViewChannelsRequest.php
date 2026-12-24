<?php

namespace App\Modules\SocialAccounts\Http\Requests;

use App\Modules\Identity\Models\User;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use LogicException;

/** Every member can see the logins the workspace connected and the platforms it can connect. */
class ViewChannelsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');

        return $user instanceof User
            && $workspace instanceof Workspace
            && Gate::forUser($user)->allows('viewAny', [Channel::class, $workspace]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }

    public function workspace(): Workspace
    {
        $workspace = $this->route('workspace');

        return $workspace instanceof Workspace ? $workspace : throw new LogicException('Connection authorization has not run.');
    }
}
