<?php

namespace App\Modules\Notifications\Http\Requests;

use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use LogicException;

class ListNotificationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof User;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'filter.unread' => ['sometimes', 'boolean'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function unreadOnly(): bool
    {
        return $this->boolean('filter.unread');
    }

    public function limit(): int
    {
        return (int) $this->validated('limit', 20);
    }

    public function actor(): User
    {
        $user = $this->user();

        return $user instanceof User ? $user : throw new LogicException('Notification authorization has not run.');
    }
}
