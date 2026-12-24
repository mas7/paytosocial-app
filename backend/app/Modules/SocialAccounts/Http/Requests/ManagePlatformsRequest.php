<?php

namespace App\Modules\SocialAccounts\Http\Requests;

use App\Modules\Identity\Models\User;
use App\Modules\PlatformAccess\Enums\InternalPermission;
use App\Modules\SocialAccounts\Enums\SocialPlatform;
use Illuminate\Foundation\Http\FormRequest;
use LogicException;

/** Staff with the platform settings permission list and flip the per-platform switches. */
class ManagePlatformsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->can(InternalPermission::PlatformSettingsManage->value);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->isMethod('PATCH') ? ['enabled' => ['required', 'boolean']] : [];
    }

    public function actor(): User
    {
        $user = $this->user();

        return $user instanceof User ? $user : throw new LogicException('Platform settings authorization has not run.');
    }

    public function platform(): SocialPlatform
    {
        return SocialPlatform::from((string) $this->route('platform'));
    }

    public function enabled(): bool
    {
        return $this->boolean('enabled');
    }

    public function requestId(): ?string
    {
        $requestId = $this->attributes->get('request_id');

        return is_string($requestId) ? $requestId : null;
    }
}
