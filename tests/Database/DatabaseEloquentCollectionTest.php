<?php

declare(strict_types=1);

namespace Hypervel\Tests\Database\DatabaseEloquentCollectionTest;

use Hypervel\Database\Capsule\Manager as DB;
use Hypervel\Database\ConnectionInterface;
use Hypervel\Database\Eloquent\Builder;
use Hypervel\Database\Eloquent\Casts\AsStringable;
use Hypervel\Database\Eloquent\Collection;
use Hypervel\Database\Eloquent\MissingAttributeException;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Model as Eloquent;
use Hypervel\Database\Eloquent\ModelNotFoundException;
use Hypervel\Database\Schema\Builder as SchemaBuilder;
use Hypervel\Support\Collection as BaseCollection;
use Hypervel\Support\Str;
use Hypervel\Tests\Database\Fixtures\Enums\ArrayableStatus;
use Hypervel\Tests\TestCase;
use InvalidArgumentException;
use JMac\Testing\Double;
use JMac\Testing\Integrations\PHPUnit\VerifiesDoubles;
use LogicException;
use PHPUnit\Framework\Attributes\TestWith;
use TypeError;

use function get_class;
use function str_contains;

class DatabaseEloquentCollectionTest extends TestCase
{
    use VerifiesDoubles;

    /**
     * Setup the database schema.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $db = new DB;

        $db->addConnection([
            'driver' => 'sqlite',
            'database' => ':memory:',
        ]);

        $db->bootEloquent();
        $db->setAsGlobal();

        $this->createSchema();
    }

    protected function createSchema()
    {
        $this->schema()->create('users', function ($table) {
            $table->increments('id');
            $table->string('email')->unique();
        });

        $this->schema()->create('articles', function ($table) {
            $table->increments('id');
            $table->integer('user_id');
            $table->string('title');
        });

        $this->schema()->create('comments', function ($table) {
            $table->increments('id');
            $table->integer('article_id');
            $table->string('content');
        });
    }

    protected function tearDown(): void
    {
        $this->schema()->drop('users');
        $this->schema()->drop('articles');
        $this->schema()->drop('comments');

        parent::tearDown();
    }

    public function testAddingItemsToCollection(): void
    {
        $c = new Collection(['foo']);
        $c->add('bar')->add('baz');
        $this->assertEquals(['foo', 'bar', 'baz'], $c->all());
    }

    public function testGettingMaxItemsFromCollection(): void
    {
        $c = new Collection([(object) ['foo' => 10], (object) ['foo' => 20]]);
        $this->assertEquals(20, $c->max('foo'));
    }

    public function testGettingMinItemsFromCollection(): void
    {
        $c = new Collection([(object) ['foo' => 10], (object) ['foo' => 20]]);
        $this->assertEquals(10, $c->min('foo'));
    }

    public function testContainsIndicatesIfModelInArray(): void
    {
        $mockModel = (new CollectionModel)->forceFill(['id' => 1]);
        $mockModel2 = (new CollectionModel)->forceFill(['id' => 2]);
        $mockModel3 = (new CollectionModel)->forceFill(['id' => 3]);
        $c = new Collection([$mockModel, $mockModel2]);

        $this->assertTrue($c->contains($mockModel));
        $this->assertTrue($c->contains($mockModel2));
        $this->assertFalse($c->contains($mockModel3));

        $this->assertFalse($c->doesntContain($mockModel));
        $this->assertFalse($c->doesntContain($mockModel2));
        $this->assertTrue($c->doesntContain($mockModel3));
    }

    public function testContainsIndicatesIfDifferentModelInArray(): void
    {
        $mockModelFoo = (new CollectionModel)->forceFill(['id' => 1]);
        $mockModelBar = (new User)->forceFill(['id' => 1]);
        $c = new Collection([$mockModelFoo]);

        $this->assertTrue($c->contains($mockModelFoo));
        $this->assertFalse($c->contains($mockModelBar));

        $this->assertFalse($c->doesntContain($mockModelFoo));
        $this->assertTrue($c->doesntContain($mockModelBar));
    }

    // REMOVED: testContainsIndicatesIfKeyedModelInArray - contains() and doesntContain() take a model or a
    // closure in Hypervel. A model key is looked up with find().
    #[TestWith(['contains', 1])]
    #[TestWith(['contains', '1'])]
    #[TestWith(['contains', null])]
    #[TestWith(['doesntContain', 1])]
    public function testContainsRejectsAModelKey(string $method, int|string|null $key): void
    {
        $collection = new Collection([(new CollectionModel)->forceFill(['id' => 1])]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Use find($key) !== null to check for a model by its key.');

        $collection->{$method}($key);
    }

    public function testContainsDistinguishesExactAndDistinctKeylessModels(): void
    {
        $model = new CollectionModel;
        $collection = new Collection([$model]);

        $this->assertTrue($collection->contains($model));
        $this->assertFalse($collection->doesntContain($model));
        $this->assertFalse($collection->contains(new CollectionModel));
        $this->assertTrue($collection->doesntContain(new CollectionModel));
    }

    public function testFindRejectsNullModelKeysWithoutNarrowingScalarKeyCompatibility(): void
    {
        $keyless = new CollectionModel;
        $keylessCollection = new Collection([$keyless]);

        $this->assertNull($keylessCollection->find(0));
        $this->assertNull($keylessCollection->find('0'));
        $this->assertNull($keylessCollection->find(''));

        $integerKey = (new CollectionModel)->forceFill(['id' => 5]);
        $leadingZeroKey = (new CollectionModel)->forceFill(['id' => '05']);

        $this->assertSame($integerKey, (new Collection([$integerKey]))->find('05'));
        $this->assertSame($integerKey, (new Collection([$integerKey]))->find('5.0'));
        $this->assertSame($integerKey, (new Collection([$integerKey]))->find('5e0'));
        $this->assertSame($leadingZeroKey, (new Collection([$leadingZeroKey]))->find(5));

        $this->assertNull((new Collection([$integerKey]))->find('5 .0'));
        $this->assertNull((new Collection([(new CollectionModel)->forceFill(['id' => 9007199254740992])]))->find('9007199254740993.0'));
    }

    // REMOVED: testContainsWithMultipleArguments and testContainsKeyAndValueIndicatesIfModelInArray - contains()
    // and doesntContain() take a model or a closure on an Eloquent collection in Hypervel. An attribute is
    // compared in a closure.
    #[TestWith(['contains', ['name', 'Taylor']])]
    #[TestWith(['contains', ['name', '=', 'Taylor']])]
    #[TestWith(['doesntContain', ['name', 'Taylor']])]
    public function testContainsRejectsAKeyAndValue(string $method, array $arguments): void
    {
        $collection = new Collection([(new CollectionModel)->forceFill(['name' => 'Taylor'])]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Compare an attribute in a closure');

        $collection->{$method}(...$arguments);
    }

    public function testContainsTakesAClosureAndNoOtherCallable(): void
    {
        $collection = new Collection([(new CollectionModel)->forceFill(['id' => 1])]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('take a model or a closure');

        $collection->contains([$this, 'name']);
    }

    #[TestWith(['containsStrict', 'contains()'])]
    #[TestWith(['doesntContainStrict', 'doesntContain()'])]
    public function testStrictContainsMethodsAreNotSupported(string $method, string $replacement): void
    {
        $model = (new CollectionModel)->forceFill(['id' => 1]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("{$method}() is not supported on an Eloquent collection. Use {$replacement}");

        (new Collection([$model]))->{$method}($model);
    }

    public function testContainsClosureIndicatesIfModelInArray(): void
    {
        $mockModel1 = (new CollectionModel)->forceFill(['id' => 1]);
        $mockModel2 = (new CollectionModel)->forceFill(['id' => 2]);
        $c = new Collection([$mockModel1, $mockModel2]);

        $this->assertTrue($c->contains(function ($model) {
            return $model->getKey() < 2;
        }));
        $this->assertFalse($c->contains(function ($model) {
            return $model->getKey() > 2;
        }));

        $this->assertFalse($c->doesntContain(function ($model) {
            return $model->getKey() < 2;
        }));
        $this->assertTrue($c->doesntContain(function ($model) {
            return $model->getKey() > 2;
        }));
    }

    public function testFindMethodFindsModelById(): void
    {
        $mockModel = (new CollectionModel)->forceFill(['id' => 1]);
        $c = new Collection([$mockModel]);

        $this->assertSame($mockModel, $c->find(1));
        // Hypervel's find() takes no default.
        $this->assertSame('taylor', $c->find(2) ?? 'taylor');
    }

    public function testFindMethodFindsManyModelsById(): void
    {
        $model1 = (new CollectionModel)->forceFill(['id' => 1]);
        $model2 = (new CollectionModel)->forceFill(['id' => 2]);
        $model3 = (new CollectionModel)->forceFill(['id' => 3]);

        $c = new Collection;
        $this->assertInstanceOf(Collection::class, $c->findMany([]));
        $this->assertCount(0, $c->findMany([1]));

        $c->push($model1);
        $this->assertCount(1, $c->findMany([1]));
        $this->assertEquals(1, $c->findMany([1])->first()->id);
        $this->assertCount(0, $c->findMany([2]));

        $c->push($model2)->push($model3);
        $this->assertCount(1, $c->findMany([2]));
        $this->assertEquals(2, $c->findMany([2])->first()->id);
        $this->assertCount(2, $c->findMany([2, 3, 4]));
        $this->assertCount(2, $c->findMany(collect([2, 3, 4])));
        $this->assertEquals([2, 3], $c->findMany(collect([2, 3, 4]))->pluck('id')->all());
        $this->assertEquals([2, 3], $c->findMany([2, 3, 4])->pluck('id')->all());
    }

    public function testLookupsCompareEnumKeysByValue(): void
    {
        $model = (new NonIncrementingModel)->setKeyType('string')->forceFill(['id' => CollectionKey::Open->value]);
        $models = new Collection([$model]);

        $this->assertSame($model, $models->findOrFail(CollectionKey::Open));
        $this->assertSame([$model], $models->findManyOrFail([CollectionKey::Open, 'open'])->all());

        $model->mergeCasts(['id' => CollectionKey::class]);
        $this->assertSame($model, $models->find('open'));
        $this->assertSame($model, $models->find(CollectionKey::Open));

        // An enum that is Arrayable is still one key, not a list.
        $pending = (new NonIncrementingModel)->setKeyType('string')->forceFill(['id' => 'pending']);
        $this->assertSame($pending, (new Collection([$pending]))->find(ArrayableStatus::pending));
        $this->assertSame([$model], $models->findManyOrFail($models)->all());
    }

    public function testLookupsCompareStringableKeysByValue(): void
    {
        $model = (new NonIncrementingModel)->mergeCasts(['id' => AsStringable::class])->forceFill(['id' => '2']);
        $models = new Collection([$model]);

        $this->assertTrue($models->contains($model->newFromBuilder(['id' => '2'])));
        $this->assertNull($models->find(1));
        $this->assertSame($model, $models->find(2));
        $this->assertNull((new Collection([(new CollectionModel)->forceFill(['id' => 1])]))->find(Str::of('2')));
    }

    public function testLookupsDistinguishNumericTextKeys(): void
    {
        $first = (new NonIncrementingModel)->setKeyType('string')->forceFill(['id' => '0012']);
        $second = (new NonIncrementingModel)->setKeyType('string')->forceFill(['id' => '12']);
        $models = new Collection([$first, $second]);

        $this->assertSame($second, $models->find('12'));
        $this->assertSame($second, $models->find(12));
        $this->assertNull($models->find('012'));
        $this->assertSame([$second], $models->findMany([12])->values()->all());
        $this->assertSame([$second], $models->findManyOrFail(['12'])->values()->all());
        $this->assertNull((new Collection([$first]))->find('12'));
    }

    public function testLookupsReadKeysByTheTypeOfEachModel(): void
    {
        $order = (new CollectionModel)->forceFill(['id' => 1]);
        $first = (new NonIncrementingModel)->setKeyType('string')->forceFill(['id' => '0012']);
        $second = (new NonIncrementingModel)->setKeyType('string')->forceFill(['id' => '12']);

        foreach ([[$order, $first, $second], [$first, $second, $order]] as $items) {
            $models = new Collection($items);

            $this->assertSame($first, $models->find('0012'));
            $this->assertSame($order, $models->find('01'));
            $this->assertSame([$first], $models->findMany(['0012'])->values()->all());
        }

        $this->expectExceptionObject((new ModelNotFoundException)->setModel(CollectionModel::class, [99]));

        // Both models have the key "0012", which must not hide that 99 is missing.
        (new Collection([(new CollectionModel)->forceFill(['id' => 12]), $first]))->findManyOrFail(['0012', 99]);
    }

    public function testLookupsKeepTheFractionsOfFloatKeys(): void
    {
        $model = (new NonIncrementingModel)->setKeyType('string')->mergeCasts(['id' => 'float'])->forceFill(['id' => 1.25]);
        $models = new Collection([$model]);

        $this->assertSame([], $models->findMany([1])->all());
        $this->assertSame([$model], $models->findMany(['1.25'])->all());
        $this->assertSame($model, $models->find(1.25));
    }

    public function testTextKeysWithoutADeclaredTypeIdentifyDifferentModels(): void
    {
        $first = (new NonIncrementingModel)->forceFill(['id' => '0012']);
        $second = (new NonIncrementingModel)->forceFill(['id' => '12']);
        $models = new Collection([$first, $second]);

        $this->assertFalse($first->is($second));
        $this->assertCount(2, $models->unique());
        $this->assertSame([$first], $models->diff([$second])->all());
    }

    public function testFindDoesNotMatchNullModelKeys(): void
    {
        $keyless = new CollectionModel;
        $emptyString = (new CollectionModel)->setKeyType('string')->forceFill(['id' => '']);
        $zero = (new CollectionModel)->forceFill(['id' => 0]);

        $collection = new Collection([$keyless, $emptyString, $zero]);

        $this->assertSame($emptyString, $collection->find(''));
        $this->assertSame($zero, $collection->find(0));
        $this->assertSame([$emptyString], $collection->findMany([''])->values()->all());
        $this->assertSame([$zero], $collection->findMany([0])->values()->all());

        $this->assertSame([], (new Collection([$keyless]))->findMany([''])->all());
    }

    public function testFindRejectsADefault(): void
    {
        $collection = new Collection([(new CollectionModel)->forceFill(['id' => 1])]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('find() takes one key and no default. Use find($key) ?? $default.');

        $collection->find(2, 'taylor'); // @phpstan-ignore hypervel.extraArguments (The test checks that the call is rejected.)
    }

    #[TestWith(['findMany', null])]
    #[TestWith(['findMany', false])]
    #[TestWith(['findManyOrFail', null])]
    #[TestWith(['findManyOrFail', true])]
    public function testFindManyRejectsNullAndBoolKeys(string $method, ?bool $key): void
    {
        $collection = new Collection([(new CollectionModel)->forceFill(['id' => 1])]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('A list of keys cannot contain null or a bool.');

        $collection->{$method}([1, $key]);
    }

    #[TestWith(['find'])]
    #[TestWith(['findOrFail'])]
    #[TestWith(['findMany'])]
    #[TestWith(['findManyOrFail'])]
    public function testFindMethodsRejectAModelWithoutAKey(string $method): void
    {
        $collection = new Collection([(new CollectionModel)->forceFill(['id' => 1])]);
        $keyless = new CollectionModel;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('model has no key, so it cannot be used to find a model in a collection.');

        $collection->{$method}(str_contains($method, 'Many') ? [$keyless] : $keyless);
    }

    public function testFindOrFailFindsModelById(): void
    {
        $mockModel = (new CollectionModel)->forceFill(['id' => 1]);
        $c = new Collection([$mockModel]);

        $this->assertSame($mockModel, $c->findOrFail(1));
    }

    public function testFindOrFailHonorsCustomCollectionLookups(): void
    {
        $model = new CollectionModel;
        $collection = Double::for(new Collection([$model]))->passthru();
        $collection->expects('find')->with('alias')->returns($model);

        $this->assertSame($model, $collection->findOrFail('alias'));
    }

    public function testFindOrFailFindsManyModelsById(): void
    {
        $model1 = (new CollectionModel)->forceFill(['id' => 1]);
        $model2 = (new CollectionModel)->forceFill(['id' => 2]);

        $c = new Collection;
        $this->assertInstanceOf(Collection::class, $c->findManyOrFail([]));
        $this->assertCount(0, $c->findManyOrFail([]));

        $c->push($model1);
        $this->assertCount(1, $c->findManyOrFail([1]));
        $this->assertEquals(1, $c->findManyOrFail([1])->first()->id);

        $c->push($model2);
        $this->assertCount(2, $c->findManyOrFail([1, 2]));
        $this->assertSame([$model1, $model2], $c->findManyOrFail([1, 1, 2])->all());

        $this->expectExceptionObject(new ModelNotFoundException('No query results for model [Hypervel\Tests\Database\DatabaseEloquentCollectionTest\CollectionModel] 3'));

        $c->findManyOrFail([1, 2, 3]);
    }

    public function testFindOrFailComparesDistinctKeys(): void
    {
        $model = (new CollectionModel)->forceFill(['id' => 1]);
        $models = new Collection([$model, $model]);

        $this->assertSame([$model, $model], $models->findManyOrFail([1, '01'])->all());

        $this->expectExceptionObject((new ModelNotFoundException)->setModel(CollectionModel::class, [2]));

        $models->findManyOrFail([1, 2]);
    }

    public function testFindOrFailFindsManyModelsByArrayableIds(): void
    {
        $model1 = (new CollectionModel)->forceFill(['id' => 1]);
        $model2 = (new CollectionModel)->forceFill(['id' => 2]);

        $collection = new Collection;
        $this->assertInstanceOf(Collection::class, $collection->findManyOrFail(new BaseCollection));
        $this->assertCount(0, $collection->findManyOrFail(new BaseCollection));

        $collection->push($model1);
        $this->assertCount(1, $collection->findManyOrFail(new BaseCollection([1])));
        $this->assertEquals(1, $collection->findManyOrFail(new BaseCollection([1]))->first()->id);

        $collection->push($model2);
        $this->assertCount(2, $collection->findManyOrFail(new BaseCollection([1, 2])));
        $this->assertSame([$model1, $model2], $collection->findManyOrFail(new BaseCollection([1, 1, 2]))->all());

        $this->expectExceptionObject(new ModelNotFoundException('No query results for model [Hypervel\Tests\Database\DatabaseEloquentCollectionTest\CollectionModel] 3'));

        $collection->findManyOrFail(new BaseCollection([1, 3]));
    }

    public function testFindOrFailFindsModelByModelInstance(): void
    {
        $model = (new CollectionModel)->forceFill(['id' => 1, 'other_id' => 2]);
        $collection = new Collection([$model]);

        $this->assertSame($model, $collection->findOrFail($model));

        $this->expectExceptionObject((new ModelNotFoundException)->setModel(CollectionModel::class, 2));

        $collection->findOrFail((new CollectionModel)->forceFill(['id' => 2]));
    }

    public function testFindOrFailRejectsMissingArrayableIdsFromEmptyCollection(): void
    {
        $this->expectException(ModelNotFoundException::class);

        (new Collection)->findManyOrFail(collect([1]));
    }

    public function testFindOrFailThrowsExceptionWithMessageWhenOtherModelsArePresent(): void
    {
        $model = (new CollectionModel)->forceFill(['id' => 1]);

        $c = new Collection([$model]);

        $this->expectExceptionObject(new ModelNotFoundException('No query results for model [Hypervel\Tests\Database\DatabaseEloquentCollectionTest\CollectionModel] 2'));

        $c->findOrFail(2);
    }

    public function testFindOrFailThrowsExceptionWithoutMessageWhenOtherModelsAreNotPresent(): void
    {
        $c = new Collection;

        $this->expectExceptionObject(new ModelNotFoundException(''));

        $c->findOrFail(1);
    }

    public function testLoadMethodEagerLoadsGivenRelationships(): void
    {
        $model = Double::for(Model::class)->strict();
        $builder = Double::for(Builder::class)->strict();
        $model->expects('newQueryWithoutRelationships')->returns($builder);
        $builder->expects('with')->with(['bar', 'baz'])->returns($builder);
        $builder->expects('eagerLoadRelations')->with([$model])->returns(['results']);
        $c = new Collection([$model]);
        $c->load(['bar', 'baz']);

        $this->assertEquals(['results'], $c->all());
    }

    public function testLoadMissingWithoutRelationsDoesNotBuildAQuery(): void
    {
        $model = Double::for(Model::class)->strict();
        $model->expects('newQueryWithoutRelationships')->never();
        $collection = new Collection([$model]);

        $this->assertSame($collection, $collection->loadMissing([]));
    }

    public function testCollectionDictionaryReturnsModelKeys(): void
    {
        $one = (new CollectionModel)->forceFill(['id' => 1]);

        $two = (new CollectionModel)->forceFill(['id' => 2]);

        $three = (new CollectionModel)->forceFill(['id' => 3]);

        $c = new Collection([$one, $two, $three]);

        $this->assertEquals([1, 2, 3], $c->modelKeys());
    }

    // Hypervel: merge() is not supported on an Eloquent collection. concat() and unique() keep one model per key.
    public function testCollectionMergesWithGivenCollection(): void
    {
        $one = (new CollectionModel)->forceFill(['id' => 1]);

        $two = (new CollectionModel)->forceFill(['id' => 2]);

        $three = (new CollectionModel)->forceFill(['id' => 3]);

        $c1 = new Collection([$one, $two]);
        $c2 = new Collection([$two, $three]);

        $this->assertEquals(new Collection([$one, $two, $three]), $c1->concat($c2)->unique());
    }

    public function testMergeIsNotSupported(): void
    {
        $collection = new Collection([(new CollectionModel)->forceFill(['id' => 1])]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('merge() is not supported on an Eloquent collection. Use concat() to append the models, and concat($items)->unique() to keep one model per key.');

        $collection->merge([(new CollectionModel)->forceFill(['id' => 2])]); // @phpstan-ignore hypervel.unsupportedCall (The test checks that the call is rejected.)
    }

    public function testCollectionDictionaryRejectsModelsWithoutAKeyValue(): void
    {
        $emptyString = (new CollectionModel)->setKeyType('string')->forceFill(['id' => '']);

        $this->assertSame(['' => $emptyString], (new Collection([$emptyString]))->getDictionary());

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('A [' . CollectionModel::class . '] model without a key value cannot be compared by key.');

        (new Collection([$emptyString, new CollectionModel]))->getDictionary();
    }

    public function testGetDictionaryRejectsAListOfModels(): void
    {
        $collection = new Collection([(new CollectionModel)->forceFill(['id' => 1])]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('getDictionary() takes no arguments. Call it on a collection of the models.');

        $collection->getDictionary([(new CollectionModel)->forceFill(['id' => 2])]); // @phpstan-ignore hypervel.extraArguments (The test checks that the call is rejected.)
    }

    // REMOVED: testCollectionMergeSkipsNullModelKeys - merge() is not supported on an Eloquent collection.

    #[TestWith(['unique'])]
    #[TestWith(['diff'])]
    #[TestWith(['intersect'])]
    public function testCollectionDictionaryOperationsRejectModelsWithoutPrimaryKeys(string $method): void
    {
        $model = (new CollectionModel)->setKeyName(null);
        $collection = new Collection([$model]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The [' . CollectionModel::class . '] model has no primary key.');

        $method === 'unique' ? $collection->unique() : $collection->{$method}([$model]);
    }

    public function testKeylessCollectionsCanBeConcatenatedAndDeduplicatedByAnExplicitColumn(): void
    {
        $one = (new CollectionModel)->setKeyName(null)->forceFill(['name' => 'Taylor']);
        $two = (new CollectionModel)->setKeyName(null)->forceFill(['name' => 'Abigail']);
        $collection = (new Collection([$one]))->concat([$two, $one]);

        $this->assertSame([$one, $two, $one], $collection->all());
        $this->assertSame([$one, $two], $collection->unique('name')->values()->all());
    }

    public function testMap(): void
    {
        $one = new CollectionModel;
        $two = new CollectionModel;

        $c = new Collection([$one, $two]);

        $cAfterMap = $c->map(function ($item) {
            return $item;
        });

        $this->assertEquals($c->all(), $cAfterMap->all());
        $this->assertInstanceOf(Collection::class, $cAfterMap);
    }

    public function testMappingToNonModelsReturnsABaseCollection(): void
    {
        $one = new CollectionModel;
        $two = new CollectionModel;

        $c = (new Collection([$one, $two]))->map(function ($item) {
            return 'not-a-model';
        });

        $this->assertEquals(BaseCollection::class, get_class($c));
    }

    public function testMapWithKeys(): void
    {
        $one = new CollectionModel;
        $two = new CollectionModel;

        $c = new Collection([$one, $two]);

        $key = 0;
        $cAfterMap = $c->mapWithKeys(function ($item) use (&$key) {
            return [$key++ => $item];
        });

        $this->assertEquals($c->all(), $cAfterMap->all());
        $this->assertInstanceOf(Collection::class, $cAfterMap);
    }

    public function testMapWithKeysToNonModelsReturnsABaseCollection(): void
    {
        $one = new CollectionModel;
        $two = new CollectionModel;

        $key = 0;
        $c = (new Collection([$one, $two]))->mapWithKeys(function ($item) use (&$key) {
            return [$key++ => 'not-a-model'];
        });

        $this->assertEquals(BaseCollection::class, get_class($c));
    }

    public function testCollectionDiffsWithGivenCollection(): void
    {
        $one = (new CollectionModel)->forceFill(['id' => 1]);

        $two = (new CollectionModel)->forceFill(['id' => 2]);

        $three = (new CollectionModel)->forceFill(['id' => 3]);

        $c1 = new Collection([$one, $two]);
        $c2 = new Collection([$two, $three]);

        $this->assertEquals(new Collection([$one]), $c1->diff($c2));
    }

    #[TestWith(['diff'])]
    #[TestWith(['intersect'])]
    #[TestWith(['unique'])]
    public function testComparingByKeyRejectsModelsWithoutAKeyValue(string $method): void
    {
        $emptyString = (new CollectionModel)->setKeyType('string')->forceFill(['id' => '']);
        $collection = new Collection([new CollectionModel]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('A [' . CollectionModel::class . '] model without a key value cannot be compared by key.');

        $method === 'unique' ? $collection->unique() : $collection->{$method}(new Collection([$emptyString]));
    }

    public function testCollectionReturnsDuplicateBasedOnlyOnKeys(): void
    {
        $one = new CollectionModel;
        $two = new CollectionModel;
        $three = new CollectionModel;
        $four = new CollectionModel;
        $one->id = 1;
        $one->someAttribute = '1';
        $two->id = 1;
        $two->someAttribute = '2';
        $three->id = 1;
        $three->someAttribute = '3';
        $three->setTable('other_table');
        $four->id = 2;
        $four->someAttribute = '4';

        $collection = Collection::make([$one, $two, $four, $three]);

        $this->assertSame([1 => $two, 3 => $three], $collection->duplicates()->all());
        $this->assertSame([1 => $two, 3 => $three], $collection->duplicatesStrict()->all());
    }

    public function testCollectionDuplicatesWithKey(): void
    {
        $one = new CollectionModel;
        $two = new CollectionModel;
        $three = new CollectionModel;

        $one->someAttribute = '1';
        $two->someAttribute = '2';
        $three->someAttribute = '1';

        $duplicates = Collection::make([$one, $two, $three])->duplicates('someAttribute');
        $this->assertSame([2 => '1'], $duplicates->all());
        $this->assertSame(BaseCollection::class, $duplicates::class);

        $duplicates = Collection::make([$one, $two, $three])->duplicatesStrict('someAttribute');
        $this->assertSame([2 => '1'], $duplicates->all());
        $this->assertSame(BaseCollection::class, $duplicates::class);

        $duplicates = Collection::make([$one, $two, $three])->duplicates(
            static fn (CollectionModel $model): int => (int) $model->someAttribute
        );
        $this->assertSame([2 => 1], $duplicates->all());
        $this->assertSame(BaseCollection::class, $duplicates::class);
    }

    public function testCollectionIntersectAndDiffRejectNull(): void
    {
        $collection = new Collection([(new CollectionModel)->forceFill(['id' => 1])]);

        foreach (['intersect', 'diff'] as $method) {
            try {
                $collection->{$method}(null);

                $this->fail("{$method}(null) did not throw.");
            } catch (TypeError $exception) {
                $this->assertStringContainsString('must be of type Traversable|array, null given', $exception->getMessage());
            }
        }
    }

    public function testCollectionIntersectsWithGivenCollection(): void
    {
        $one = (new CollectionModel)->forceFill(['id' => 1]);

        $two = (new CollectionModel)->forceFill(['id' => 2]);

        $three = (new CollectionModel)->forceFill(['id' => 3]);

        $c1 = new Collection([$one, $two]);
        $c2 = new Collection([$two, $three]);

        $this->assertEquals(new Collection([$two]), $c1->intersect($c2));
    }

    public function testCollectionReturnsUniqueItems(): void
    {
        $one = (new CollectionModel)->forceFill(['id' => 1]);

        $two = (new CollectionModel)->forceFill(['id' => 2]);

        $c = new Collection([$one, $two, $two]);

        $this->assertEquals(new Collection([$one, $two]), $c->unique());
    }

    public function testCollectionReturnsUniqueStrictBasedOnKeysOnly(): void
    {
        $one = new CollectionModel;
        $two = new CollectionModel;
        $three = new CollectionModel;
        $four = new CollectionModel;
        $one->id = 1;
        $one->someAttribute = '1';
        $two->id = 1;
        $two->someAttribute = '2';
        $three->id = 1;
        $three->someAttribute = '3';
        $four->id = 2;
        $four->someAttribute = '4';

        $uniques = Collection::make([$one, $two, $three, $four])->unique()->all();
        $this->assertSame([$three, $four], $uniques);

        $uniques = Collection::make([$one, $two, $three, $four])->unique(null, true)->all();
        $this->assertSame([$three, $four], $uniques);
    }

    // REMOVED: testOnlyReturnsCollectionWithGivenModelKeys and testExceptReturnsCollectionWithoutGivenModelKeys -
    // only() and except() are not supported on an Eloquent collection, where they would select by model key
    // while the base collection selects by collection key.
    #[TestWith(['only', 'Use findMany() to select models by key, or toBase()->only() to select by collection key.'])]
    #[TestWith(['except', 'Use reject() to drop models by key, or toBase()->except() to drop by collection key.'])]
    public function testOnlyAndExceptAreNotSupported(string $method, string $replacement): void
    {
        $collection = new Collection([(new CollectionModel)->forceFill(['id' => 1])]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("{$method}() is not supported on an Eloquent collection. {$replacement}");

        $collection->{$method}([1]);
    }

    public function testNewInstanceIsUsedByEloquentCollectionMethods(): void
    {
        $one = new CollectionModel;
        $one->id = 1;
        $two = new CollectionModel;
        $two->id = 2;
        $three = new CollectionModel;
        $three->id = 3;

        $collection = new TestEloquentCollectionWithExtraState([$one, $two], 'model-tag');

        $merged = $collection->concat([$two, $three])->unique();
        $this->assertInstanceOf(TestEloquentCollectionWithExtraState::class, $merged);
        $this->assertSame('model-tag', $merged->tag);
        $this->assertSame([$one, $two, $three], $merged->values()->all());

        $diff = $collection->diff(new Collection([$two, $three]));
        $this->assertInstanceOf(TestEloquentCollectionWithExtraState::class, $diff);
        $this->assertSame('model-tag', $diff->tag);
        $this->assertSame([$one], $diff->values()->all());

        $intersect = $collection->intersect(new Collection([$two, $three]));
        $this->assertInstanceOf(TestEloquentCollectionWithExtraState::class, $intersect);
        $this->assertSame('model-tag', $intersect->tag);
        $this->assertSame([$two], $intersect->values()->all());

        $unique = (new TestEloquentCollectionWithExtraState([$one, $one, $two], 'unique-tag'))->unique();
        $this->assertInstanceOf(TestEloquentCollectionWithExtraState::class, $unique);
        $this->assertSame('unique-tag', $unique->tag);
        $this->assertSame([$one, $two], $unique->values()->all());

        $found = $collection->findMany([1, 2]);
        $this->assertInstanceOf(TestEloquentCollectionWithExtraState::class, $found);
        $this->assertSame('model-tag', $found->tag);
        $this->assertSame([$one, $two], $found->values()->all());

        $empty = new TestEloquentCollectionWithExtraState([], 'empty-tag');

        $emptyFound = $empty->findMany([1]);
        $this->assertInstanceOf(TestEloquentCollectionWithExtraState::class, $emptyFound);
        $this->assertSame('empty-tag', $emptyFound->tag);
        $this->assertEmpty($emptyFound->all());

        $fresh = $empty->fresh();
        $this->assertInstanceOf(TestEloquentCollectionWithExtraState::class, $fresh);
        $this->assertSame('empty-tag', $fresh->tag);
        $this->assertEmpty($fresh->all());
    }

    public function testEloquentCollectionBaseDowngradesDoNotUseNewInstance(): void
    {
        $model = new CollectionModel;
        $model->id = 1;

        $collection = new TestEloquentCollectionWithExtraState([$model], 'model-tag');

        $keys = $collection->keys();
        $this->assertInstanceOf(BaseCollection::class, $keys);
        $this->assertNotInstanceOf(TestEloquentCollectionWithExtraState::class, $keys);
        $this->assertSame([0], $keys->all());

        $plucked = $collection->pluck('id');
        $this->assertInstanceOf(BaseCollection::class, $plucked);
        $this->assertNotInstanceOf(TestEloquentCollectionWithExtraState::class, $plucked);
        $this->assertSame([1], $plucked->all());
    }

    // REMOVED: testMakeHiddenAddsHiddenOnEntireCollection, testMakeVisibleRemovesHiddenFromEntireCollection,
    // testMergeHiddenAddsHiddenOnEntireCollection, testMergeVisibleRemovesHiddenFromEntireCollection,
    // testSetVisibleReplacesVisibleOnEntireCollection, testSetHiddenReplacesHiddenOnEntireCollection and
    // testMakeVisibleRemovesHiddenAndIncludesVisible - a model cannot change what it hides in Hypervel,
    // and there is no $visible list.

    public function testAppendsAddsTestOnEntireCollection(): void
    {
        $c = new Collection([new CollectionModel]);
        $c = $c->append('test');

        $this->assertEquals(['test' => 'test'], $c[0]->toArray());
    }

    public function testSetAppendsSetsAppendedPropertiesOnEntireCollection(): void
    {
        $c = new Collection([new AppendingUser]);
        $c->setAppends(['other_appended_field']);

        $this->assertEquals(
            [['other_appended_field' => 'bye']],
            $c->toArray()
        );
    }

    public function testWithoutAppendsRemovesAppendsOnEntireCollection(): void
    {
        $this->seedData();
        $c = AppendingUser::query()->get();
        $this->assertSame('hello', $c->toArray()[0]['appended_field']);

        $c = $c->withoutAppends();
        $this->assertArrayNotHasKey('appended_field', $c->toArray()[0]);
    }

    public function testNonModelRelatedMethods(): void
    {
        $a = new Collection([['foo' => 'bar'], ['foo' => 'baz']]);
        $b = new Collection(['a', 'b', 'c']);
        $this->assertEquals(BaseCollection::class, get_class($a->pluck('foo')));
        $this->assertEquals(BaseCollection::class, get_class($a->keys()));
        $this->assertEquals(BaseCollection::class, get_class($a->collapse()));
        $this->assertEquals(BaseCollection::class, get_class($a->flatten()));
        $this->assertEquals(BaseCollection::class, get_class($a->zip(['a', 'b'], ['c', 'd'])));
        $this->assertEquals(BaseCollection::class, get_class($a->countBy('foo')));
        $this->assertEquals(BaseCollection::class, get_class($b->flip()));
        $this->assertEquals(BaseCollection::class, get_class($a->partition('foo', '=', 'bar')));
        $this->assertEquals(BaseCollection::class, get_class($a->partition('foo', 'bar')));

        $models = new Collection([
            (new CollectionModel)->forceFill(['team' => 'a', 'name' => 'bar']),
            (new CollectionModel)->forceFill(['team' => 'a', 'name' => 'baz']),
        ]);

        $groups = $models->mapToGroups(fn (CollectionModel $model) => ['values' => $model->name]);
        $this->assertSame(BaseCollection::class, get_class($groups));
        $this->assertSame(['bar', 'baz'], $groups->get('values')->all());

        $values = $models->chunk(1)->mapSpread(fn (CollectionModel $model) => $model->name);
        $this->assertSame(BaseCollection::class, get_class($values));
        $this->assertSame(['bar', 'baz'], $values->all());

        $windows = $models->sliding(2);
        $this->assertSame(BaseCollection::class, get_class($windows));
        $this->assertSame(Collection::class, get_class($windows->first()));
        $this->assertSame(['bar', 'baz'], $windows->first()->pluck('name')->all());

        $groups = $models->groupBy(['team', 'name']);
        $this->assertSame(BaseCollection::class, get_class($groups));
        $this->assertSame(Collection::class, get_class($groups->get('a')->get('bar')));
        $this->assertSame(['bar'], $groups->get('a')->get('bar')->pluck('name')->all());
    }

    public function testMultiply(): void
    {
        $a = new CollectionModel;
        $b = new CollectionModel;

        $c = new Collection([$a, $b]);

        $this->assertSame([], $c->multiply(-1)->all());
        $this->assertSame([], $c->multiply(0)->all());

        $this->assertEquals([$a, $b], $c->multiply(1)->all());

        $this->assertEquals([$a, $b, $a, $b, $a, $b], $c->multiply(3)->all());
    }

    public function testQueueableCollectionImplementation(): void
    {
        $c = new Collection([new CollectionModel, new CollectionModel]);
        $this->assertEquals(CollectionModel::class, $c->getQueueableClass());
    }

    public function testQueueableCollectionImplementationThrowsExceptionOnMultipleModelTypes(): void
    {
        $this->expectExceptionObject(new LogicException('Queueing collections with multiple model types is not supported.'));

        $c = new Collection([new CollectionModel, (object) ['id' => 'something']]);
        $c->getQueueableClass();
    }

    public function testQueueableRelationshipsReturnsOnlyRelationsCommonToAllModels(): void
    {
        // This is needed to prevent loading non-existing relationships on polymorphic model collections (#26126)
        $c = new Collection([
            new class {
                public function getQueueableRelations()
                {
                    return ['user'];
                }
            },
            new class {
                public function getQueueableRelations()
                {
                    return ['user', 'comments'];
                }
            },
        ]);

        $this->assertEquals(['user'], $c->getQueueableRelations());
    }

    public function testQueueableRelationshipsIgnoreCollectionKeys(): void
    {
        $c = new Collection([
            'foo' => new class {
                /**
                 * Get the relationships for the queueable entity.
                 */
                public function getQueueableRelations(): array
                {
                    return [];
                }
            },
            'bar' => new class {
                /**
                 * Get the relationships for the queueable entity.
                 */
                public function getQueueableRelations(): array
                {
                    return [];
                }
            },
        ]);

        $this->assertSame([], $c->getQueueableRelations());
    }

    public function testEmptyCollectionStayEmptyOnFresh(): void
    {
        $c = new Collection;
        $this->assertEquals($c, $c->fresh());
    }

    public function testCanConvertCollectionOfModelsToEloquentQueryBuilder(): void
    {
        $one = Double::for(Model::class)->strict();
        $one->expects('getKeyForDatabase')->returns(1);

        $two = Double::for(Model::class)->strict();
        $two->expects('getKeyForDatabase')->returns(2);

        $c = new Collection([$one, $two]);

        $mocBuilder = Double::for(Builder::class)->strict();
        $one->expects('newModelQuery')->returns($mocBuilder);
        $mocBuilder->expects('whereKey')->with([1, 2])->returns($mocBuilder);
        $this->assertInstanceOf(Builder::class, $c->toQuery());
    }

    public function testConvertingEmptyCollectionToQueryThrowsException(): void
    {
        $this->expectException(LogicException::class);

        $c = new Collection;
        $c->toQuery();
    }

    public function testConvertingCollectionWithoutModelKeysToQueryThrowsException(): void
    {
        $model = Double::for(new CollectionModel)->passthru();
        $model->expects('newModelQuery')->never();

        $this->expectException(MissingAttributeException::class);

        (new Collection([$model]))->toQuery();
    }

    public function testConvertingMixedCollectionToQueryChecksTypesBeforeModelKeys(): void
    {
        $this->expectException(LogicException::class);

        (new Collection([new CollectionModel, new User]))->toQuery();
    }

    public function testLoadExistsShouldCastBool(): void
    {
        $this->seedData();
        $user = User::with('articles')->first();
        $user->articles->loadExists('comments');
        $commentsExists = $user->articles->pluck('comments_exists')->toArray();

        $this->assertContainsOnlyBool($commentsExists);
    }

    public function testWithNonScalarKey(): void
    {
        $fooKey = new TestKey('foo');
        $foo = (new NonIncrementingModel)->forceFill(['id' => $fooKey]);

        $barKey = new TestKey('bar');
        $bar = (new NonIncrementingModel)->forceFill(['id' => $barKey]);

        $collection = new Collection([$foo, $bar]);

        // Hypervel has no only() or except() on an Eloquent collection: findMany() and diff() read the same keys.
        $this->assertCount(1, $collection->findMany([$fooKey]));
        $this->assertSame($foo, $collection->findMany([$fooKey])->first());

        $this->assertCount(1, $collection->diff([$foo]));
        $this->assertSame($bar, $collection->diff([$foo])->first());
    }

    public function testPluck(): void
    {
        $model1 = (new CollectionModel)->forceFill(['id' => 1, 'name' => 'John', 'country' => 'US']);
        $model2 = (new CollectionModel)->forceFill(['id' => 2, 'name' => 'Jane', 'country' => 'NL']);
        $model3 = (new CollectionModel)->forceFill(['id' => 3, 'name' => 'Taylor', 'country' => 'US']);

        $c = new Collection;

        $c->push($model1)->push($model2)->push($model3);

        $this->assertInstanceOf(BaseCollection::class, $c->pluck('id'));
        $this->assertEquals([1, 2, 3], $c->pluck('id')->all());

        $this->assertInstanceOf(BaseCollection::class, $c->pluck('id', 'id'));
        $this->assertEquals([1 => 1, 2 => 2, 3 => 3], $c->pluck('id', 'id')->all());
        $this->assertInstanceOf(BaseCollection::class, $c->pluck('test'));

        $this->assertEquals(['John (US)', 'Jane (NL)', 'Taylor (US)'], $c->pluck(fn (CollectionModel $model) => "{$model->name} ({$model->country})")->all());
    }

    /**
     * Helpers...
     */
    protected function seedData()
    {
        $user = User::create(['id' => 1, 'email' => 'taylorotwell@gmail.com']);

        Article::query()->insert([
            ['user_id' => 1, 'title' => 'Another title'],
            ['user_id' => 1, 'title' => 'Another title'],
            ['user_id' => 1, 'title' => 'Another title'],
        ]);

        Comment::query()->insert([
            ['article_id' => 1, 'content' => 'Another comment'],
            ['article_id' => 2, 'content' => 'Another comment'],
        ]);
    }

    /**
     * Get a database connection instance.
     *
     * @return ConnectionInterface
     */
    protected function connection()
    {
        return Eloquent::getConnectionResolver()->connection();
    }

    /**
     * Get a schema builder instance.
     *
     * @return SchemaBuilder
     */
    protected function schema()
    {
        return $this->connection()->getSchemaBuilder();
    }
}

class CollectionModel extends Model
{
    protected array $hidden = ['hidden'];

    public function getTestAttribute(): string
    {
        return 'test';
    }
}

class TestEloquentCollectionWithExtraState extends Collection
{
    public function __construct(mixed $items = [], public string $tag = '')
    {
        parent::__construct($items);
    }

    protected function newInstance(mixed $items = []): static
    {
        return new static($items, $this->tag);
    }
}

enum CollectionKey: string
{
    case Open = 'open';
}

class NonIncrementingModel extends Model
{
    public bool $incrementing = false;
}

class User extends Model
{
    protected ?string $table = 'users';

    protected array $guarded = [];

    public bool $timestamps = false;

    public function articles()
    {
        return $this->hasMany(Article::class, 'user_id');
    }
}

class Article extends Model
{
    protected ?string $table = 'articles';

    protected array $guarded = [];

    public bool $timestamps = false;

    public function comments()
    {
        return $this->hasMany(Comment::class, 'article_id');
    }
}

class Comment extends Model
{
    protected ?string $table = 'comments';

    protected array $guarded = [];

    public bool $timestamps = false;
}

class TestKey
{
    public function __construct(private readonly string $key)
    {
    }

    public function __toString(): string
    {
        return $this->key;
    }
}

class AppendingUser extends Model
{
    protected ?string $table = 'users';

    protected array $guarded = [];

    public bool $timestamps = false;

    protected array $appends = ['appended_field'];

    public function getAppendedFieldAttribute(): string
    {
        return 'hello';
    }

    public function getOtherAppendedFieldAttribute(): string
    {
        return 'bye';
    }

    public function articles()
    {
        return $this->hasMany(Article::class, 'user_id');
    }
}
