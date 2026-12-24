<?php

namespace App\Modules\Operations\Http\Requests;

use App\Modules\Identity\Models\User;
use App\Modules\PlatformAccess\Enums\InternalPermission;
use Illuminate\Foundation\Http\FormRequest;
use LogicException;

class ViewOperationsRequest extends FormRequest
{
    protected InternalPermission $permission = InternalPermission::PlatformOperationsView;

    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->can($this->permission->value);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }

    public function actor(): User
    {
        $user = $this->user();

        return $user instanceof User ? $user : throw new LogicException('Operations authorization has not run.');
    }

    public function requestId(): ?string
    {
        $requestId = $this->attributes->get('request_id');

        return is_string($requestId) ? $requestId : null;
    }
}
