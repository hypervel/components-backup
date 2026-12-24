<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Concerns;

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
     * Determine if the given value has the format of the model's unique identifiers.
     *
     * A lookup by key matches no row for a value that fails this, so a malformed key from a URL is a
     * missing row on every database and not a query error on the ones with a native type for it.
     */
    public function isValidUniqueId(mixed $value): bool
    {
        return true;
    }

    /**
     * Get the columns that should receive a unique identifier.
     *
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        return [];
    }
}
