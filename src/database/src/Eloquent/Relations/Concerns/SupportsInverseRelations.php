<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Relations\Concerns;

use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\RelationNotFoundException;

trait SupportsInverseRelations
{
    /**
     * The name of the inverse relationship.
     */
    protected ?string $inverseRelationship = null;

    // chaperone() and withoutChaperone() are not supported in Hypervel: inverse() and withoutInverse()
    // are the one name for each. The inverse relationship is not guessed, so its name is required.

    /**
     * Instruct Eloquent to link the related models back to the parent after the relationship query has run.
     *
     * @return $this
     *
     * @throws RelationNotFoundException
     */
    public function inverse(string $relation): static
    {
        if (! $this->getModel()->isRelation($relation)) {
            throw RelationNotFoundException::make($this->getModel(), $relation);
        }

        if ($this->inverseRelationship === null) {
            $this->query->afterQuery(function (iterable $result): iterable {
                return $this->inverseRelationship
                    ? $this->applyInverseRelationToCollection($result, $this->getParent())
                    : $result;
            });
        }

        $this->inverseRelationship = $relation;

        return $this;
    }

    /**
     * Set the inverse relation on all models in a collection.
     *
     * @template TModels of iterable<mixed, mixed>
     *
     * @param TModels $models
     * @return TModels
     */
    protected function applyInverseRelationToCollection(iterable $models, ?Model $parent = null): iterable
    {
        $parent ??= $this->getParent();

        foreach ($models as $model) {
            $model instanceof Model && $this->applyInverseRelationToModel($model, $parent);
        }

        // @phpstan-ignore return.type (@TODO: Remove once PHPStan preserves iterable templates after foreach.)
        return $models;
    }

    /**
     * Set the inverse relation on a model.
     *
     * @template TModel of Model
     *
     * @param TModel $model
     * @return TModel
     */
    protected function applyInverseRelationToModel(Model $model, ?Model $parent = null): Model
    {
        if ($inverse = $this->getInverseRelationship()) {
            $parent ??= $this->getParent();

            $model->setRelation($inverse, $parent);
        }

        return $model;
    }

    /**
     * Get the name of the inverse relationship.
     */
    public function getInverseRelationship(): ?string
    {
        return $this->inverseRelationship;
    }

    /**
     * Remove the inverse relationship for this query.
     *
     * @return $this
     */
    public function withoutInverse(): static
    {
        $this->inverseRelationship = null;

        return $this;
    }
}
