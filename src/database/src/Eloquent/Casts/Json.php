<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Casts;

use function is_float;
use function is_int;
use function json_decode;
use function json_encode;

class Json
{
    private const int MAXIMUM_NESTING_DEPTH = 512;

    // Unlike Laravel, there is no encodeUsing() or decodeUsing(): a process-wide hook changes how every
    // JSON cast in the worker stores and reads its value. A column that needs its own encoding uses a cast class.

    /**
     * Encode the given value.
     */
    public static function encode(mixed $value, int $flags = 0): string|false
    {
        // Eloquent writers replace false with an error that names the model attribute.
        return json_encode($value, $flags, self::MAXIMUM_NESTING_DEPTH);
    }

    /**
     * Decode the given value.
     */
    public static function decode(mixed $value, ?bool $associative = true): mixed
    {
        // SQLite returns a JSON number stored in a json or jsonb column as an int or float, which decodes to itself.
        if (is_int($value) || is_float($value)) {
            return $value;
        }

        // An empty string is Eloquent's established empty stored representation.
        return $value === ''
            ? null
            : json_decode($value, $associative, self::MAXIMUM_NESTING_DEPTH + 1, JSON_THROW_ON_ERROR);
    }
}
