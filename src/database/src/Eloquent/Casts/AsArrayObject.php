<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Casts;

use Hypervel\Contracts\Database\Eloquent\Castable;
use Hypervel\Contracts\Database\Eloquent\CastsAttributes;
use Hypervel\Contracts\Database\Eloquent\RequiresRetrievedAttribute;
use Hypervel\Database\Eloquent\JsonEncodingException;
use Hypervel\Database\Eloquent\Model;
use JsonSerializable;
use Traversable;

use function is_array;
use function is_null;
use function iterator_to_array;
use function json_last_error_msg;

class AsArrayObject implements Castable
{
    /**
     * Get the caster class to use when casting from / to this cast target.
     *
     * @return CastsAttributes<ArrayObject<array-key, mixed>, iterable<array-key, mixed>>
     */
    public static function castUsing(array $arguments): CastsAttributes
    {
        return new class implements CastsAttributes, RequiresRetrievedAttribute {
            /**
             * Transform the attribute from the underlying model values.
             *
             * @return null|ArrayObject<array-key, mixed>
             */
            public function get(Model $model, string $key, mixed $value, array $attributes): ?ArrayObject
            {
                if (! isset($attributes[$key])) {
                    return null;
                }

                $data = Json::decode($attributes[$key]);

                if (! is_array($data)) {
                    Json::validateNonArray($model, $key, $data);

                    return null;
                }

                return new ArrayObject($data, ArrayObject::ARRAY_AS_PROPS);
            }

            /**
             * Transform the attribute to its underlying model values.
             *
             * @return array<array-key, null|string>
             */
            public function set(Model $model, string $key, mixed $value, array $attributes): array
            {
                // whereNull() matches SQL NULL but misses the JSON text 'null'.
                if (is_null($value)) {
                    return [$key => null];
                }

                // JSON encoding a plain Traversable such as a generator would discard its items.
                $encoded = Json::encode(
                    $value instanceof Traversable && ! $value instanceof JsonSerializable ? iterator_to_array($value) : $value
                );

                if ($encoded === false) {
                    throw JsonEncodingException::forAttribute($model, $key, json_last_error_msg());
                }

                return [$key => $encoded];
            }

            /**
             * Determine if the assigned object can be cached as the attribute value.
             */
            public function shouldCacheObject(Model $model, string $key, object $value): bool
            {
                return $value instanceof ArrayObject;
            }

            /**
             * Serialize the attribute for an array or JSON response.
             *
             * @param array<array-key, mixed> $attributes
             * @return array<array-key, mixed>
             */
            public function serialize(Model $model, string $key, mixed $value, array $attributes): array
            {
                return $value->getArrayCopy();
            }
        };
    }
}
