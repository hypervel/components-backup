<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent;

use Closure;
use Hypervel\Database\Eloquent\Relations\HasMany;
use Hypervel\Database\Eloquent\Relations\HasManyThrough;
use Hypervel\Database\Eloquent\Relations\HasOne;
use Hypervel\Database\Eloquent\Relations\HasOneOrMany;
use Hypervel\Database\Eloquent\Relations\HasOneThrough;
use Hypervel\Database\Eloquent\Relations\MorphMany;
use Hypervel\Database\Eloquent\Relations\MorphOneOrMany;

/**
 * @template TIntermediateModel of Model
 * @template TDeclaringModel of Model
 * @template TLocalRelationship of HasOneOrMany<TIntermediateModel, TDeclaringModel, *>
 */
class PendingHasThroughRelationship
{
    /**
     * Create a pending has-many-through or has-one-through relationship.
     *
     * @param TDeclaringModel $rootModel
     * @param TLocalRelationship $localRelationship
     */
    public function __construct(
        protected Model $rootModel,
        protected HasOneOrMany $localRelationship,
    ) {
    }

    /**
     * Define the distant relationship that this model has.
     *
     * @template TRelatedModel of Model
     *
     * @param Closure(TIntermediateModel): (HasMany<TRelatedModel, TIntermediateModel>|HasOne<TRelatedModel, TIntermediateModel>|MorphMany<TRelatedModel, TIntermediateModel>|MorphOneOrMany<TRelatedModel, TIntermediateModel, *>) $callback
     * @return (
     *     TLocalRelationship is HasMany<TIntermediateModel, TDeclaringModel>|MorphMany<TIntermediateModel, TDeclaringModel>
     *     ? HasManyThrough<TRelatedModel, TIntermediateModel, TDeclaringModel>
     *     : (
     *          $callback is Closure(TIntermediateModel): (HasMany<TRelatedModel, TIntermediateModel>|MorphMany<TRelatedModel, TIntermediateModel>)
     *          ? HasManyThrough<TRelatedModel, TIntermediateModel, TDeclaringModel>
     *          : HasOneThrough<TRelatedModel, TIntermediateModel, TDeclaringModel>
     *     )
     * )
     */
    public function has(Closure $callback): HasManyThrough|HasOneThrough
    {
        // Unlike Laravel, the distant relationship is not named by a string, and a string that names a
        // function is not called: pass a closure, as in has(fn (Car $car) => $car->owner()).
        $distantRelation = $callback($this->localRelationship->getRelated());

        if ($distantRelation instanceof HasMany || $distantRelation instanceof MorphMany
            || $this->localRelationship instanceof HasMany || $this->localRelationship instanceof MorphMany) {
            $returnedRelation = $this->rootModel->hasManyThrough(
                $distantRelation->getRelatedClass(),
                $this->localRelationship->getRelatedClass(),
                $this->localRelationship->getForeignKeyName(),
                $distantRelation->getForeignKeyName(),
                $this->localRelationship->getLocalKeyName(),
                $distantRelation->getLocalKeyName(),
            );
        } else {
            $returnedRelation = $this->rootModel->hasOneThrough(
                $distantRelation->getRelatedClass(),
                $this->localRelationship->getRelatedClass(),
                $this->localRelationship->getForeignKeyName(),
                $distantRelation->getForeignKeyName(),
                $this->localRelationship->getLocalKeyName(),
                $distantRelation->getLocalKeyName(),
            );
        }

        if ($this->localRelationship instanceof MorphOneOrMany) {
            $returnedRelation->whereMorphClass(
                $returnedRelation->qualifyThroughColumn($this->localRelationship->getMorphType()),
                $this->localRelationship->getMorphClass()
            );
        }

        if ($distantRelation instanceof MorphOneOrMany) {
            $returnedRelation->whereMorphClass($distantRelation->getQualifiedMorphType(), $distantRelation->getMorphClass());
        }

        return $returnedRelation;
    }

    // Unlike Laravel, hasFoo() is not read as has('foo'): a method's name carries no meaning.
}
