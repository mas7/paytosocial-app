<?php

namespace App\Logging;

use Throwable;

/**
 * Removes secrets from text and structured data before it is logged or
 * stored: credentials (bearer tokens, API and Stripe keys, webhook secrets,
 * JWTs, OAuth codes, states, and PKCE verifiers), signatures, URL query
 * secrets, and card numbers (Luhn-checked). Array keys that name secrets,
 * such as Authorization, Cookie, password, token, or card, hide their whole value.
 */
final class SensitiveDataRedactor
{
    public const MASK = '[REDACTED]';

    private const SENSITIVE_KEY = '/(authorization|cookie|password|passwd|secret|token|api[_-]?key|signature|verifier|^code$|^state$|^card$|card_?number|cvc|cvv|iban|pm_last_four|session|private[_-]?key)/i';

    /** @var array<string, string> */
    private const PATTERNS = [
        '/\bBearer\s+[A-Za-z0-9\-._~+\/]+=*/i' => 'Bearer '.self::MASK,
        '/\b(?:sk|rk|pk)_(?:live|test)_[A-Za-z0-9]+/' => self::MASK,
        '/\bwhsec_[A-Za-z0-9+\/=]+/' => self::MASK,
        '/\bptsl_(?:live|test)_[A-Za-z0-9]+/' => self::MASK,
        '/\bt=\d+,v1=[A-Fa-f0-9]+(?:,v0=[A-Fa-f0-9]+)?/' => self::MASK,
        '/\beyJ[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+/' => self::MASK,
        '/(?<=[?&\s,;]|^)(access_token|refresh_token|id_token|client_secret|code|state|code_verifier|token|api_key|key|password|signature|session)=[^&\s"\'<>,;]+/i' => '$1='.self::MASK,
    ];

    public function redactString(string $text): string
    {
        $text = (string) preg_replace(array_keys(self::PATTERNS), array_values(self::PATTERNS), $text);

        return (string) preg_replace_callback(
            '/\b\d(?:[ -]?\d){12,18}\b/',
            fn (array $match): string => $this->isCardNumber($match[0]) ? self::MASK : $match[0],
            $text,
        );
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public function redactArray(array $data): array
    {
        $redacted = [];

        foreach ($data as $key => $value) {
            $redacted[$key] = is_string($key) && preg_match(self::SENSITIVE_KEY, $key) === 1 && $value !== null
                ? self::MASK
                : $this->redactValue($value);
        }

        return $redacted;
    }

    /** The exception class, message, location, and trace, with secrets removed. */
    public function redactThrowable(Throwable $exception): string
    {
        $summary = $exception::class.': '.$this->redactString($exception->getMessage())
            ." in {$exception->getFile()}:{$exception->getLine()}\n"
            .$this->redactString($exception->getTraceAsString());

        $previous = $exception->getPrevious();

        return $previous === null ? $summary : $summary."\nCaused by ".$this->redactThrowable($previous);
    }

    private function redactValue(mixed $value): mixed
    {
        return match (true) {
            is_string($value) => $this->redactString($value),
            is_array($value) => $this->redactArray($value),
            $value instanceof Throwable => $this->redactThrowable($value),
            default => $value,
        };
    }

    private function isCardNumber(string $candidate): bool
    {
        $digits = (string) preg_replace('/\D/', '', $candidate);
        $length = strlen($digits);

        if ($length < 13 || $length > 19) {
            return false;
        }

        $sum = 0;

        foreach (str_split(strrev($digits)) as $position => $digit) {
            $value = (int) $digit * ($position % 2 === 1 ? 2 : 1);
            $sum += $value > 9 ? $value - 9 : $value;
        }

        return $sum % 10 === 0;
    }
}
