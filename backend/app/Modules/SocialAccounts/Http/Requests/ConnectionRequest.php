<?php

namespace App\Modules\SocialAccounts\Http\Requests;

use App\Modules\Identity\Models\User;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\SocialAccounts\Models\SocialConnection;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use LogicException;

/**
 * Listing a login's destinations, refreshing its token and removing it all
 * need the connect-account permission. The login is looked up in the
 * workspace only after that, so another workspace's login, or a removed one,
 * is not found.
 */
class ConnectionRequest extends FormRequest
{
    private ?SocialConnection $connection = null;

    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');

        return $user instanceof User
            && $workspace instanceof Workspace
            && Gate::forUser($user)->allows('connect', [Channel::class, $workspace]);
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

    public function connection(): SocialConnection
    {
        return $this->connection ??= SocialConnection::query()
            ->where('workspace_id', $this->workspace()->id)
            ->whereKey((string) $this->route('connection'))
            ->firstOrFail();
    }

    /** @return list<string> the platforms this login can yield channels on */
    protected function yieldedPlatforms(): array
    {
        return array_map(fn (SocialPlatform $platform): string => $platform->value, $this->connection()->provider->platforms());
    }
}
