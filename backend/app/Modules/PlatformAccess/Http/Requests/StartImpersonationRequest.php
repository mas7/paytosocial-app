<?php

namespace App\Modules\PlatformAccess\Http\Requests;

use App\Modules\Identity\Models\User;
use App\Modules\PlatformAccess\Enums\InternalPermission;
use App\Modules\PlatformAccess\Queries\SessionImpersonator;
use Illuminate\Foundation\Http\FormRequest;
use LogicException;

/**
 * A platform admin with the impersonate permission, not already impersonating,
 * may sign in as a customer. Staff accounts (any internal role or platform
 * permission) and the admin themselves cannot be impersonated.
 */
class StartImpersonationRequest extends FormRequest
{
    public function authorize(SessionImpersonator $impersonator): bool
    {
        $admin = $this->user();
        $target = $this->route('user');

        return $admin instanceof User
            && $target instanceof User
            && $admin->can(InternalPermission::PlatformUsersImpersonate->value)
            && ! ($this->hasSession() && $impersonator->isImpersonating($this->session()))
            && ! $target->is($admin)
            && ! $this->isStaff($target);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }

    public function admin(): User
    {
        $user = $this->user();

        return $user instanceof User ? $user : throw new LogicException('Impersonation authorization has not run.');
    }

    public function target(): User
    {
        $target = $this->route('user');

        return $target instanceof User ? $target : throw new LogicException('Impersonation authorization has not run.');
    }

    public function requestId(): ?string
    {
        $requestId = $this->attributes->get('request_id');

        return is_string($requestId) ? $requestId : null;
    }

    private function isStaff(User $user): bool
    {
        return $user->roles()->exists()
            || $user->getAllPermissions()
                ->pluck('name')
                ->contains(fn (string $name): bool => str_starts_with($name, 'platform.'));
    }
}
