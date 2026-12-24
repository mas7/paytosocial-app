<?php

namespace App\Modules\PlatformAccess\Http\Requests;

use App\Modules\Identity\Models\User;
use App\Modules\PlatformAccess\Queries\SessionImpersonator;
use Illuminate\Foundation\Http\FormRequest;
use LogicException;

/**
 * Any signed-in session may ask to stop impersonating; the Action answers
 * NOT_IMPERSONATING when there is no impersonator to return to.
 */
class StopImpersonationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof User;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }

    public function impersonatedUser(): User
    {
        $user = $this->user();

        return $user instanceof User ? $user : throw new LogicException('Impersonation authorization has not run.');
    }

    public function impersonatorId(): ?string
    {
        return $this->hasSession() ? app(SessionImpersonator::class)->id($this->session()) : null;
    }

    public function impersonatorFingerprint(): ?string
    {
        return $this->hasSession() ? app(SessionImpersonator::class)->storedFingerprint($this->session()) : null;
    }

    public function requestId(): ?string
    {
        $requestId = $this->attributes->get('request_id');

        return is_string($requestId) ? $requestId : null;
    }
}
