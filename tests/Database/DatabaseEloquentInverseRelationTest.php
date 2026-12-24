<?php

declare(strict_types=1);

namespace Hypervel\Tests\Database;

use Closure;
use Hypervel\Database\Eloquent\Builder;
use Hypervel\Database\Eloquent\Collection;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\RelationNotFoundException;
use Hypervel\Database\Eloquent\Relations\BelongsTo;
use Hypervel\Database\Eloquent\Relations\Concerns\SupportsInverseRelations;
use Hypervel\Database\Eloquent\Relations\Relation;
use Hypervel\Database\SQLiteConnection;
use Hypervel\Tests\TestCase;
use JMac\Testing\Double;
use JMac\Testing\Integrations\PHPUnit\VerifiesDoubles;
use JMac\Testing\Matching\Argument;
use PDO;
use ReflectionFunction;

use function array_map;
use function range;

class DatabaseEloquentInverseRelationTest extends TestCase
{
    use VerifiesDoubles;

    public function testBuilderCallbackIsNotAppliedWhenInverseRelationIsNotSet(): void
    {
        $builder = Double::for(Builder::class)->strict();
        $builder->expects('getModel')->returns(new HasInverseRelationRelatedStub);
        $builder->expects('afterQuery')->never();

        new HasInverseRelationStub($builder, new HasInverseRelationParentStub);
    }

    public function testBuilderCallbackIsNotSetIfInverseRelationIsEmptyString(): void
    {
        $builder = Double::for(Builder::class)->strict();
        $builder->expects('getModel')->times(3)->returns(new HasInverseRelationRelatedStub);
        $builder->expects('afterQuery')->never();

        $this->expectException(RelationNotFoundException::class);

        (new HasInverseRelationStub($builder, new HasInverseRelationParentStub))->inverse('');
    }

    public function testBuilderCallbackIsNotSetIfInverseRelationshipDoesNotExist(): void
    {
        $builder = Double::for(Builder::class)->strict();
        $builder->expects('getModel')->times(3)->returns(new HasInverseRelationRelatedStub);
        $builder->expects('afterQuery')->never();

        $this->expectException(RelationNotFoundException::class);

        (new HasInverseRelationStub($builder, new HasInverseRelationParentStub))->inverse('foo');
    }

    public function testWithoutInverseMethodRemovesInverseRelation(): void
    {
        $builder = Double::for(Builder::class)->strict();
        $builder->expects('getModel')->times(2)->returns(new HasInverseRelationRelatedStub);
        $builder->expects('afterQuery')->returns($builder);

        $relation = (new HasInverseRelationStub($builder, new HasInverseRelationParentStub));
        $this->assertNull($relation->getInverseRelationship());

        $relation->inverse('test');
        $this->assertSame('test', $relation->getInverseRelationship());

        $relation->withoutInverse();
        $this->assertNull($relation->getInverseRelationship());
    }

    public function testBuilderCallbackIsAppliedWhenInverseRelationIsSet(): void
    {
        $parent = new HasInverseRelationParentStub;

        $builder = Double::for(Builder::class)->strict();
        $builder->expects('getModel')->times(2)->returns(new HasInverseRelationRelatedStub);
        $builder->expects('afterQuery')->with(Argument::satisfies(function (Closure $callback) use ($parent): bool {
            $relation = (new ReflectionFunction($callback))->getClosureThis();

            return $relation instanceof HasInverseRelationStub && $relation->getParent() === $parent;
        }))->returns($builder);

        (new HasInverseRelationStub($builder, $parent))->inverse('test');
    }

    public function testBuilderCallbackAppliesInverseRelationToAllModelsInResult(): void
    {
        $builder = Double::for(Builder::class)->strict();
        $builder->expects('getModel')->times(2)->returns(new HasInverseRelationRelatedStub);

        // Capture the callback so that we can manually call it.
        $afterQuery = null;
        $builder->expects('afterQuery')->with(Argument::capture($afterQuery))->returns($builder);

        $parent = new HasInverseRelationParentStub;
        (new HasInverseRelationStub($builder, $parent))->inverse('test');

        $results = Collection::times(5, fn (): HasInverseRelationRelatedStub => new HasInverseRelationRelatedStub);

        foreach ($results as $model) {
            $this->assertEmpty($model->getRelations());
            $this->assertFalse($model->relationLoaded('test'));
        }

        $results = $afterQuery($results);

        foreach ($results as $model) {
            $this->assertNotEmpty($model->getRelations());
            $this->assertTrue($model->relationLoaded('test'));
            $this->assertSame($parent, $model->test);
        }
    }

    public function testInverseRelationIsNotSetIfInverseRelationIsUnset(): void
    {
        $builder = Double::for(Builder::class)->strict();
        $builder->expects('getModel')->times(2)->returns(new HasInverseRelationRelatedStub);

        // Capture the callback so that we can manually call it.
        $afterQuery = null;
        $builder->expects('afterQuery')->with(Argument::capture($afterQuery))->returns($builder);

        $parent = new HasInverseRelationParentStub;
        $relation = (new HasInverseRelationStub($builder, $parent));
        $relation->inverse('test');

        $results = Collection::times(5, fn (): HasInverseRelationRelatedStub => new HasInverseRelationRelatedStub);
        foreach ($results as $model) {
            $this->assertEmpty($model->getRelations());
        }
        $results = $afterQuery($results);
        foreach ($results as $model) {
            $this->assertNotEmpty($model->getRelations());
            $this->assertSame($parent, $model->getRelation('test'));
        }

        // Reset the inverse relation
        $relation->withoutInverse();

        $results = Collection::times(5, fn (): HasInverseRelationRelatedStub => new HasInverseRelationRelatedStub);
        foreach ($results as $model) {
            $this->assertEmpty($model->getRelations());
        }
        $results = $afterQuery($results);
        foreach ($results as $model) {
            $this->assertEmpty($model->getRelations());
        }
    }

    // REMOVED: testProvidesPossibleInverseRelationBasedOnParent, testProvidesPossibleInverseRelationBasedOnForeignKey,
    // testProvidesPossibleRecursiveRelationsIfRelatedIsTheSameClassAsParent, testGuessesInverseRelationBasedOnParent,
    // testGuessesPossibleInverseRelationBasedOnForeignKey, testGuessesRecursiveInverseRelationsIfRelatedIsSameClassAsParent,
    // testSetsGuessedInverseRelationBasedOnParent, testSetsRecursiveInverseRelationsIfRelatedIsSameClassAsParent and
    // testSetsGuessedInverseRelationBasedOnForeignKey - Hypervel does not guess the inverse relationship. inverse()
    // requires its name.

    public function testOnlyHydratesInverseRelationOnModels(): void
    {
        $builder = (new Builder((new SQLiteConnection(new PDO('sqlite::memory:')))->query()))->setModel(new HasInverseRelationRelatedStub);
        $parent = new HasInverseRelationParentStub;
        $relation = (new HasInverseRelationStub($builder, $parent))->inverse('test');

        $models = array_map(fn (): HasInverseRelationRelatedStub => new HasInverseRelationRelatedStub, range(1, 6));
        $relation->exposeApplyInverseRelationToCollection([
            $models[0],
            12345,
            $models[1],
            $models[2],
            Model::class,
            $models[3],
            true,
            [],
            $models[4],
            'foo',
            new class {
            },
            $models[5],
        ]);

        foreach ($models as $model) {
            $this->assertTrue($model->relationLoaded('test'));
            $this->assertSame($parent, $model->test);
        }
    }
}

class HasInverseRelationParentStub extends Model
{
    protected static bool $unguarded = true;

    protected ?string $primaryKey = 'id';
}

class HasInverseRelationRelatedStub extends Model
{
    protected static bool $unguarded = true;

    protected ?string $primaryKey = 'id';

    public function test(): BelongsTo
    {
        return $this->belongsTo(HasInverseRelationParentStub::class);
    }
}

class HasInverseRelationStub extends Relation
{
    use SupportsInverseRelations;

    // None of these methods will actually be called - they're just needed to fill out `Relation`
    public function match(array $models, Collection $results, $relation): array
    {
        return $models;
    }

    public function initRelation(array $models, $relation): array
    {
        return $models;
    }

    public function getResults(): mixed
    {
        return $this->query->get();
    }

    public function addConstraints(): void
    {
    }

    public function addEagerConstraints(array $models): void
    {
    }

    // Expose access to protected methods for testing
    public function exposeApplyInverseRelationToCollection($models, ?Model $parent = null)
    {
        return $this->applyInverseRelationToCollection($models, $parent);
    }
}
