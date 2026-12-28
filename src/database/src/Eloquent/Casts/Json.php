<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Casts;

use Hypervel\Database\Eloquent\Model;
use JsonException;

use function get_debug_type;
use function is_float;
use function is_int;
use function json_decode;
use function json_encode;
use function sprintf;

class Json
{
    private const int MAXIMUM_NESTING_DEPTH = 512;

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

    /**
     * Allow null for nullable columns and leave undeclared casts unrestricted.
     *
     * @internal
     *
     * @throws JsonException if the decoded value violates the column declaration
     */
    public static function validateNonArray(Model $model, string $key, mixed $decoded): void
    {
        $nullable = $model::columnMap()->nullable[$key] ?? null;

        if ($nullable === null || ($nullable && $decoded === null)) {
            return;
        }

        throw new JsonException(sprintf(
            'JSON column [%s] on [%s] must decode to an array%s, got %s.',
            $key,
            $model::class,
            $nullable ? ' or null' : '',
            get_debug_type($decoded),
        ));
    }
}
