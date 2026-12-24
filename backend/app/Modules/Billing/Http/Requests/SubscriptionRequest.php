<?php

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use LogicException;

/** Billing status and the billing portal: the signed-in user's own billing. */
class SubscriptionRequest extends FormRequest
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

    public function billableUser(): User
    {
        $user = $this->user();

        return $user instanceof User
            ? $user
            : throw new LogicException('Billing authorization has not run.');
    }
}
