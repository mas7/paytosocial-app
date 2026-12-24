<?php

namespace App\Modules\Billing\Http\Requests;

use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use LogicException;

/**
 * Starts Checkout for the signed-in user. The plan, price, and quantity are
 * chosen on the server, so any client attempt to send them is rejected.
 */
class CreateCheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof User;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'price' => ['prohibited'],
            'price_id' => ['prohibited'],
            'amount' => ['prohibited'],
            'quantity' => ['prohibited'],
            'workspaces' => ['prohibited'],
            'seats' => ['prohibited'],
            'channels' => ['prohibited'],
            'posts' => ['prohibited'],
        ];
    }

    public function billableUser(): User
    {
        $user = $this->user();

        return $user instanceof User
            ? $user
            : throw new LogicException('Checkout authorization has not run.');
    }
}
