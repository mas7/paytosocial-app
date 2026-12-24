<?php

namespace App\Modules\SocialAccounts\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * A PostgreSQL text[] column as a list of strings. Every element is written
 * quoted, so commas, spaces and braces inside a value survive the round trip.
 *
 * @implements CastsAttributes<list<string>, list<string>>
 */
final class TextArray implements CastsAttributes
{
    /** @param  array<string, mixed>  $attributes */
    public function get(Model $model, string $key, mixed $value, array $attributes): array
    {
        if (! is_string($value) || $value === '{}' || $value === '') {
            return [];
        }

        preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"|([^,{}]+)/', $value, $matches, PREG_SET_ORDER);

        return array_map(
            fn (array $match): string => $match[2] ?? (string) preg_replace('/\\\\(.)/', '$1', $match[1]),
            $matches,
        );
    }

    /** @param  array<string, mixed>  $attributes */
    public function set(Model $model, string $key, mixed $value, array $attributes): string
    {
        $elements = array_map(
            fn (mixed $element): string => '"'.addcslashes((string) $element, '"\\').'"',
            (array) $value,
        );

        return '{'.implode(',', $elements).'}';
    }
}
