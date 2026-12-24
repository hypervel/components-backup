<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Concerns;

use Hypervel\Support\Str;

use function strtolower;

trait HasUlids
{
    use HasUniqueStringIds;

    /**
     * Generate a new unique key for the model.
     */
    public function newUniqueId(): string
    {
        return strtolower((string) Str::ulid());
    }

    /**
     * Determine if the given value has the format of the model's unique identifiers.
     */
    public function isValidUniqueId(mixed $value): bool
    {
        return Str::isUlid($value);
    }
}
