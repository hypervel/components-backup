<?php

declare(strict_types=1);

namespace Hypervel\Contracts\Database\Eloquent;

use Closure;
use Hypervel\Database\Eloquent\Builder;
use Hypervel\Database\Eloquent\Relations\Relation;

/** @phpstan-require-extends Relation<*, *, *> */
interface SupportsPartialRelations
{
    /**
     * Indicate that the relation is a single result of a larger one-to-many relationship.
     *
     * @param array<string, string>|string $column a column, or a map of columns to their aggregates
     * @param null|(Closure(Builder<*>): mixed) $constraint
     * @return $this
     */
    public function ofMany(array|string $column, string $aggregate = 'MAX', ?string $relation = null, ?Closure $constraint = null): static;

    /**
     * Determine whether the relationship is a one-of-many relationship.
     */
    public function isOneOfMany(): bool;

    /**
     * Get the one of many inner join subselect query builder instance.
     *
     * @return null|Builder<*>
     */
    public function getOneOfManySubQuery(): ?Builder;
}
