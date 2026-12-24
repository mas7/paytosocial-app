<?php

namespace App\Modules\PlatformAccess\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\PlatformAccess\Enums\InternalPermission;
use App\Modules\PlatformAccess\Models\InternalAuditLog;
use Illuminate\Support\Str;
use InvalidArgumentException;

class RecordInternalAudit
{
    /**
     * @param  array<string|int, mixed>  $before
     * @param  array<string|int, mixed>  $after
     */
    public function execute(
        User $actor,
        InternalPermission $capability,
        ?string $targetType,
        ?string $targetId,
        ?string $requestId,
        array $before = [],
        array $after = [],
    ): InternalAuditLog {
        return InternalAuditLog::create([
            'actor_id' => $actor->id,
            'capability' => $capability->value,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'request_id' => $requestId,
            'before' => $this->sanitize($before),
            'after' => $this->sanitize($after),
        ]);
    }

    /**
     * @param  array<string|int, mixed>  $values
     * @return array<string|int, mixed>
     */
    private function sanitize(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $value = $this->sanitize($value);
            } elseif (! is_null($value) && ! is_scalar($value)) {
                throw new InvalidArgumentException('Audit metadata supports only arrays and scalar values.');
            }

            $values[$key] = is_string($key) && $this->isSensitive($key) ? '[REDACTED]' : $value;
        }

        return $values;
    }

    private function isSensitive(string $key): bool
    {
        return preg_match(
            '/(^|_)(password|passcode|token|secret|credentials?|authorization|api_key|private_key|signing_key|cookie|session|card|cardholder|payment_method|payment_instrument|cvc|cvv|pan|iban|bank_account|account_number|routing_number|last4|expiry|exp_month|exp_year|oauth_state|oauth_nonce|code_verifier|code_challenge|authorization_code|auth_code|nonce|cryptogram|track_data|magstripe)($|_)/',
            Str::snake($key),
        ) === 1;
    }
}
