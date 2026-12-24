<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Concerns;

use Hypervel\Database\Eloquent\Columns\ColumnMap;
use Hypervel\Support\Str;

use function array_key_exists;
use function array_keys;
use function strtolower;

trait HasUniqueIds
{
    /**
     * Indicates if the model uses unique ids.
     */
    public bool $usesUniqueIds = false;

    /**
     * Determine if the model uses unique ids.
     */
    public function usesUniqueIds(): bool
    {
        return $this->usesUniqueIds;
    }

    /**
     * Generate unique keys for the model.
     */
    public function setUniqueIds(): void
    {
        // A model that declares its columns marks each one, and each gets the id its own marker names.
        // The stored values are read directly, and the write goes through the column so a binary cast encodes it.
        if ($columns = static::$columnMaps[static::class] ?? false) {
            foreach ($columns->generatedIds as $column => $kind) {
                if (! array_key_exists($column, $this->attributes) || $this->attributes[$column] === '') {
                    $this->{$column} = $this->newUniqueIdFor($column);
                }
            }

            return;
        }

        foreach ($this->uniqueIds() as $column) {
            if (empty($this->{$column})) {
                $this->{$column} = $this->newUniqueId();
            }
        }
    }

    /**
     * Generate a new key for the model.
     */
    public function newUniqueId(): ?string
    {
        return null;
    }

    /**
     * Generate a new unique identifier for one of the model's columns.
     *
     * @internal
     */
    public function newUniqueIdFor(string $column): ?string
    {
        if (! ($columns = static::$columnMaps[static::class] ?? false)) {
            return $this->newUniqueId();
        }

        return match ($columns->generatedIds[$column]) {
            ColumnMap::ULID => strtolower((string) Str::ulid()),
            ColumnMap::UUID_V4 => (string) Str::uuid(),
            default => (string) Str::uuid7(),
        };
    }

    /**
     * Determine if the given value has the format of the model's unique identifiers.
     *
     * A lookup by key matches no row for a value that fails this, so a malformed key from a URL is a
     * missing row on every database and not a query error on the ones with a native type for it.
     */
    public function isValidUniqueId(mixed $value): bool
    {
        // The lookup is by key, so the format is the one the key column's marker names, whatever other columns are marked.
        if ($columns = static::$columnMaps[static::class] ?? false) {
            return match ($columns->keyIdKind()) {
                null => true,
                ColumnMap::ULID => Str::isUlid($value),
                default => Str::isUuid($value),
            };
        }

        return true;
    }

    /**
     * Get the columns that should receive a unique identifier.
     *
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        if ($columns = static::$columnMaps[static::class] ?? false) {
            return array_keys($columns->generatedIds);
        }

        return [];
    }
}
