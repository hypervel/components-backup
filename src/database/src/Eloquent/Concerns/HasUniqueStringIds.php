<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Concerns;

use Hypervel\Database\Eloquent\Model;

use function in_array;

trait HasUniqueStringIds
{
    /**
     * Generate a new unique key for the model.
     */
    abstract public function newUniqueId(): string;

    /**
     * Initialize the trait.
     */
    public function initializeHasUniqueStringIds(): void
    {
        $this->usesUniqueIds = true;
    }

    /**
     * Get the columns that should receive a unique identifier.
     *
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        return $this->usesUniqueIds() ? [$this->getKeyName()] : parent::uniqueIds();
    }

    /**
     * Get the auto-incrementing key type.
     */
    public function getKeyType(): string
    {
        if ($this->primaryKey !== null && in_array($this->getKeyName(), $this->uniqueIds(), true)) {
            return 'string';
        }

        return parent::getKeyType();
    }

    /**
     * Get the value indicating whether the IDs are incrementing.
     */
    public function getIncrementing(): bool
    {
        if ($this->primaryKey !== null && in_array($this->getKeyName(), $this->uniqueIds(), true)) {
            return false;
        }

        return parent::getIncrementing();
    }
}
