<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent;

/**
 * @template TModel of Model
 *
 * @implements Scope<TModel>
 */
class SoftDeletingScope implements Scope
{
    /**
     * Apply the scope to a given Eloquent query builder.
     *
     * @param Builder<TModel> $builder
     * @param TModel $model
     */
    public function apply(Builder $builder, Model $model): void
    {
        $builder->whereNull($builder->qualifyColumn($model->getQualifiedDeletedAtColumn()));
    }

    // Hypervel has no extend() method: withTrashed(), onlyTrashed(), withoutTrashed(), restore(),
    // restoreOrCreate() and createOrRestore() are methods of the Eloquent builder, and its delete() soft deletes.
}
