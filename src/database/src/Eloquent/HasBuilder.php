<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent;

use Hypervel\Database\Eloquent\Relations\Relation;
use Hypervel\Database\Query\Builder as QueryBuilder;
use InvalidArgumentException;
use UnitEnum;

use function func_num_args;

/**
 * @template TBuilder of Builder
 */
trait HasBuilder
{
    /**
     * Begin querying the model.
     *
     * @return TBuilder
     */
    public static function query(): Builder
    {
        return parent::query();
    }

    /**
     * Create a new Eloquent query builder for the model.
     *
     * @return TBuilder
     */
    public function newEloquentBuilder(QueryBuilder $query): Builder
    {
        // @phpstan-ignore return.type (The model configures the builder declared by its use of this trait.)
        return parent::newEloquentBuilder($query);
    }

    /**
     * Get a new query builder for the model's table.
     *
     * @return TBuilder
     */
    public function newQuery(): Builder
    {
        return parent::newQuery();
    }

    /**
     * Get a new query builder that doesn't have any global scopes or eager loading.
     *
     * @return TBuilder
     */
    public function newModelQuery(): Builder
    {
        return parent::newModelQuery();
    }

    /**
     * Get a new query builder with no relationships loaded.
     *
     * @return TBuilder
     */
    public function newQueryWithoutRelationships(): Builder
    {
        return parent::newQueryWithoutRelationships();
    }

    /**
     * Get a new query builder that doesn't have any global scopes.
     *
     * @return TBuilder
     */
    public function newQueryWithoutScopes(): Builder
    {
        return parent::newQueryWithoutScopes();
    }

    /**
     * Get a new query instance without a given scope.
     *
     * @param int|string $scope the scope's class name, or the name it was registered under
     * @return TBuilder
     */
    public function newQueryWithoutScope(int|string $scope): Builder
    {
        return parent::newQueryWithoutScope($scope);
    }

    /**
     * Get a new query to restore one or more models by their queueable IDs.
     *
     * @param array<array-key, mixed>|int|string $ids
     * @return TBuilder
     */
    public function newQueryForRestoration(array|int|string $ids): Builder
    {
        return parent::newQueryForRestoration($ids);
    }

    /**
     * Begin querying the model on a given connection.
     *
     * @return TBuilder
     */
    public static function on(UnitEnum|string|null $connection = null): Builder
    {
        return parent::on($connection);
    }

    /**
     * Begin querying the model on the write connection.
     *
     * @return TBuilder
     */
    public static function onWriteConnection(): Builder
    {
        return parent::onWriteConnection();
    }

    /**
     * Begin querying a model with eager loading.
     *
     * @param array<array-key, array<array-key, mixed>|(callable(Relation<*, *, *>): mixed)|string>|string $relations
     * @return TBuilder
     *
     * @throws InvalidArgumentException
     */
    public static function with(array|string $relations): Builder
    {
        Builder::ensureOneRelationArgument(func_num_args(), __FUNCTION__);

        return parent::with($relations);
    }
}
