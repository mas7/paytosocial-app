<?php

namespace App\Modules\SocialAccounts\Http\Requests;

use App\Modules\Identity\Models\User;
use App\Modules\SocialAccounts\Enums\ConnectionProvider;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use App\Modules\SocialAccounts\Models\Channel;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use LogicException;

/**
 * Starts a connect. Instagram alone can choose its login route: Facebook
 * Login (the default) or Instagram Login. A Reconnect names the login it is
 * for (connection), which must be one of this workspace's logins made
 * through the route this connect goes through.
 */
class BeginSocialOAuthRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (! $this->has('platform') && is_string($this->route('platform'))) {
            $this->merge(['platform' => $this->route('platform')]);
        }
    }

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
        return [
            'platform' => ['required', 'string', Rule::enum(SocialPlatform::class)],
            'return_url' => ['sometimes', 'string', 'max:2048'],
            'route' => [
                'sometimes',
                'string',
                Rule::in(array_column(ConnectionProvider::routesFor(SocialPlatform::Instagram), 'value')),
                Rule::prohibitedIf(fn (): bool => $this->input('platform') !== SocialPlatform::Instagram->value),
            ],
            'connection' => [
                'bail',
                'sometimes',
                'uuid',
                Rule::exists('social_connections', 'id')
                    ->where('workspace_id', $this->workspace()->id)
                    ->where('provider', $this->connectProvider()->value ?? '')
                    ->whereNull('deleted_at'),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'route.prohibited' => 'Only Instagram can be connected through a choice of login.',
            'connection.exists' => 'Reconnect a login of this workspace made through the same platform and route.',
        ];
    }

    public function loginRoute(): ?ConnectionProvider
    {
        $route = $this->validated('route');

        return is_string($route) ? ConnectionProvider::from($route) : null;
    }

    public function reconnectConnectionId(): ?string
    {
        $connection = $this->validated('connection');

        return is_string($connection) ? $connection : null;
    }

    /** The provider this connect goes through, from the raw input; null when the platform or route is not one. */
    private function connectProvider(): ?ConnectionProvider
    {
        $platform = SocialPlatform::tryFrom((string) $this->input('platform'));
        $route = $this->has('route') ? ConnectionProvider::tryFrom((string) $this->input('route')) : null;

        if ($platform === null || ($this->has('route') && $route === null)) {
            return null;
        }

        return ConnectionProvider::forPlatform($platform, $route);
    }

    public function platform(): SocialPlatform
    {
        $platform = SocialPlatform::tryFrom((string) $this->validated('platform'));

        return $platform ?? throw new LogicException('OAuth request validation has not run.');
    }

    public function returnUrl(): string
    {
        $returnUrl = $this->validated('return_url');

        return is_string($returnUrl) ? $returnUrl : '/dashboard/accounts';
    }

    public function actor(): User
    {
        $user = $this->user();

        return $user instanceof User
            ? $user
            : throw new LogicException('OAuth request authorization has not run.');
    }

    public function workspace(): Workspace
    {
        $workspace = $this->route('workspace');

        return $workspace instanceof Workspace
            ? $workspace
            : throw new LogicException('OAuth request authorization has not run.');
    }
}
