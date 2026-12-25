<?php

declare(strict_types=1);

namespace Hypervel\Tests\Database\Eloquent;

use Hypervel\Database\Eloquent\Attributes\UseEloquentBuilder;
use Hypervel\Database\Eloquent\Builder;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Query\Builder as QueryBuilder;
use Hypervel\Testbench\TestCase;
use JMac\Testing\Double;
use JMac\Testing\Integrations\PHPUnit\VerifiesDoubles;

use function array_keys;

class UseEloquentBuilderTest extends TestCase
{
    use VerifiesDoubles;

    public function testNewModelBuilderReturnsDefaultBuilderWhenNoAttribute(): void
    {
        $model = new UseEloquentBuilderTestModel;
        $query = Double::for(QueryBuilder::class)->strict();

        $builder = $model->newEloquentBuilder($query);

        $this->assertInstanceOf(Builder::class, $builder);
        $this->assertNotInstanceOf(CustomTestBuilder::class, $builder);
    }

    public function testNewModelBuilderReturnsCustomBuilderWhenAttributePresent(): void
    {
        $model = new UseEloquentBuilderTestModelWithAttribute;
        $query = Double::for(QueryBuilder::class)->strict();

        $builder = $model->newEloquentBuilder($query);

        $this->assertInstanceOf(CustomTestBuilder::class, $builder);
    }

    public function testNewModelBuilderCachesResolvedBuilderClass(): void
    {
        $model1 = new UseEloquentBuilderTestModelWithAttribute;
        $model2 = new UseEloquentBuilderTestModelWithAttribute;
        $query = Double::for(QueryBuilder::class)->strict();

        // First call should resolve and cache
        $builder1 = $model1->newEloquentBuilder($query);

        // Second call should use cache
        $builder2 = $model2->newEloquentBuilder($query);

        // Both should be CustomTestBuilder
        $this->assertInstanceOf(CustomTestBuilder::class, $builder1);
        $this->assertInstanceOf(CustomTestBuilder::class, $builder2);
    }

    public function testResolveCustomBuilderClassReturnsFalseWhenNoAttribute(): void
    {
        $model = new UseEloquentBuilderTestModel;

        $result = $model->testResolveCustomBuilderClass();

        $this->assertFalse($result);
    }

    public function testResolveCustomBuilderClassReturnsBuilderClassWhenAttributePresent(): void
    {
        $model = new UseEloquentBuilderTestModelWithAttribute;

        $result = $model->testResolveCustomBuilderClass();

        $this->assertSame(CustomTestBuilder::class, $result);
    }

    public function testDifferentModelsUseDifferentCaches(): void
    {
        $modelWithoutAttribute = new UseEloquentBuilderTestModel;
        $modelWithAttribute = new UseEloquentBuilderTestModelWithAttribute;
        $query = Double::for(QueryBuilder::class)->strict();

        $builder1 = $modelWithoutAttribute->newEloquentBuilder($query);
        $builder2 = $modelWithAttribute->newEloquentBuilder($query);

        $this->assertInstanceOf(Builder::class, $builder1);
        $this->assertNotInstanceOf(CustomTestBuilder::class, $builder1);
        $this->assertInstanceOf(CustomTestBuilder::class, $builder2);
    }

    public function testAChildCanNameTheBaseBuilderAgain(): void
    {
        $builder = (new UseEloquentBuilderTestChildWithBaseBuilder)->newEloquentBuilder(Double::for(QueryBuilder::class)->strict());

        $this->assertSame(Builder::class, $builder::class);
    }

    public function testWithForwardsAllRelationshipNamesToTheCustomBuilder(): void
    {
        $builder = UseEloquentBuilderTestModelWithAttribute::with(['author', 'publisher']);

        $this->assertInstanceOf(CustomTestBuilder::class, $builder);
        $this->assertSame(['author', 'publisher'], array_keys($builder->getEagerLoads()));
    }

    public function testStringKeyRestorationUsesCustomBuilder(): void
    {
        $id = '018f89b4-8c37-7af8-a207-cc7ca9781383';

        $builder = (new UseEloquentBuilderTestStringKeyModel)->newQueryForRestoration($id);

        $this->assertInstanceOf(CustomTestBuilder::class, $builder);
        $this->assertSame([
            [
                'type' => 'Basic',
                'column' => 'test_models.id',
                'operator' => '=',
                'value' => $id,
                'boolean' => 'and',
            ],
        ], $builder->getQuery()->wheres);
    }
}

// Test fixtures

class UseEloquentBuilderTestModel extends Model
{
    protected ?string $table = 'test_models';

    /**
     * Expose protected method for testing.
     */
    public function testResolveCustomBuilderClass(): string|false
    {
        return $this->resolveCustomBuilderClass();
    }
}

#[UseEloquentBuilder(CustomTestBuilder::class)]
class UseEloquentBuilderTestModelWithAttribute extends Model
{
    protected ?string $table = 'test_models';

    /**
     * Expose protected method for testing.
     */
    public function testResolveCustomBuilderClass(): string|false
    {
        return $this->resolveCustomBuilderClass();
    }
}

#[UseEloquentBuilder(Builder::class)]
class UseEloquentBuilderTestChildWithBaseBuilder extends UseEloquentBuilderTestModelWithAttribute
{
}

#[UseEloquentBuilder(CustomTestBuilder::class)]
class UseEloquentBuilderTestStringKeyModel extends Model
{
    protected ?string $table = 'test_models';

    protected string $keyType = 'string';
}

/**
 * @template TModel of Model
 * @extends Builder<TModel>
 */
class CustomTestBuilder extends Builder
{
}
