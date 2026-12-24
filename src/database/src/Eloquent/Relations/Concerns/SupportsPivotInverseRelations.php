<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Relations\Concerns;

use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\RelationNotFoundException;
use InvalidArgumentException;
use LogicException;

trait SupportsPivotInverseRelations
{
    /**
     * The name of the declaring model's relationship on the pivot.
     */
    protected ?string $declaringInverseRelationship = null;

    /**
     * The name of the related model's relationship on the pivot.
     */
    protected ?string $relatedInverseRelationship = null;

    // chaperone() and withoutChaperone() are not supported in Hypervel: inverse() and withoutInverse()
    // are the one name for each. The pivot's relationships are not guessed, so their names are required.

    /**
     * Instruct Eloquent to link the declaring and related models back to the pivot after the relationship query has run.
     *
     * Each name is a relationship on the pivot class given to using().
     *
     * @return $this
     *
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws RelationNotFoundException
     */
    public function inverse(?string $declaring = null, ?string $related = null): static
    {
        if ($declaring === null && $related === null) {
            throw new InvalidArgumentException('inverse() needs the name of at least one relationship on the pivot model.');
        }

        if ($this->using === null) {
            throw new LogicException('inverse() links models to a custom pivot model. Call using() with the pivot class first.');
        }

        $pivotModel = new $this->using;

        foreach ([$declaring, $related] as $relation) {
            if ($relation !== null && ! $pivotModel->isRelation($relation)) {
                throw RelationNotFoundException::make($pivotModel, $relation);
            }
        }

        $this->declaringInverseRelationship = $declaring;
        $this->relatedInverseRelationship = $related;

        return $this;
    }

    /**
     * Remove the inverse relationships for this query.
     *
     * @return $this
     */
    public function withoutInverse(): static
    {
        $this->declaringInverseRelationship = null;
        $this->relatedInverseRelationship = null;

        return $this;
    }

    /**
     * Set the inverse relationships on a pivot model instance.
     */
    protected function applyInverseRelationsToPivot(Model $pivot, Model $declaring, Model $related): void
    {
        if ($this->declaringInverseRelationship) {
            $pivot->setRelation($this->declaringInverseRelationship, $declaring);
        }

        if ($this->relatedInverseRelationship) {
            $pivot->setRelation($this->relatedInverseRelationship, $related);
        }
    }
}
