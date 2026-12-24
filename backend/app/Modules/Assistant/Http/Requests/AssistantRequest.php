<?php

namespace App\Modules\Assistant\Http\Requests;

use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use LogicException;

/** Any workspace member may use the assistant; the workspace middleware has checked membership. */
class AssistantRequest extends FormRequest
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

    public function actor(): User
    {
        $user = $this->user();

        return $user instanceof User ? $user : throw new LogicException('Assistant authorization has not run.');
    }
}
