<?php

namespace App\Modules\Webhooks\Rules;

use App\Modules\Webhooks\Support\WebhookUrlGuard;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use InvalidArgumentException;

/** The URL must be an endpoint the webhook sender is allowed to call (see WebhookUrlGuard). */
class PublicWebhookUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            app(WebhookUrlGuard::class)->check((string) $value);
        } catch (InvalidArgumentException $exception) {
            $fail($exception->getMessage());
        }
    }
}
