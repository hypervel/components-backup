<?php

declare(strict_types=1);

namespace Hypervel\Tests\Integration\Database;

use Hypervel\Database\Eloquent\Collection;
use Hypervel\Database\Eloquent\MissingAttributeException;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\HasMany;
use Hypervel\Database\LazyLoadingViolationException;
use Hypervel\Database\Schema\Blueprint;
use Hypervel\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\TestWith;

class EloquentStrictLoadingTest extends DatabaseTestCase
{
    // REMOVED: EloquentModelRelationAutoloadTest - Hypervel has no relationship autoloading. A relation is loaded
    // where the code says so, with with(), load() or loadMissing().

    protected function afterRefreshingDatabase(): void
    {
        Schema::create('test_model1', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('number')->default(1);
        });

        Schema::create('test_model2', function (Blueprint $table) {
            $table->increments('id');
            $table->foreignId('model_1_id');
        });

        Schema::create('test_model3', function (Blueprint $table) {
            $table->increments('id');
            $table->foreignId('model_2_id');
        });
    }

    public function testStrictModeThrowsAnExceptionOnLazyLoading(): void
    {
        $this->expectException(LazyLoadingViolationException::class);
        $this->expectExceptionMessageIsOrContains('is not loaded');

        EloquentStrictLoadingTestModel1::create();
        EloquentStrictLoadingTestModel1::create();

        $models = EloquentStrictLoadingTestModel1::get();

        $models[0]->modelTwos;
    }

    public function testStrictModeDoesntThrowAnExceptionOnLazyLoadingWithSingleModel(): void
    {
        EloquentStrictLoadingTestModel1::create();

        $models = EloquentStrictLoadingTestModel1::get();

        $this->assertInstanceOf(Collection::class, $models);
    }

    public function testAnUnselectedAttributeThrowsUnderStrictLoading(): void
    {
        EloquentStrictLoadingTestModel1::create();

        $models = EloquentStrictLoadingTestModel1::get(['id']);

        $this->expectExceptionObject(new MissingAttributeException($models[0], 'number'));
        $models[0]->number;
    }

    public function testStrictModeDoesntThrowAnExceptionOnEagerLoading(): void
    {
        EloquentStrictLoadingTestModel1::create();
        EloquentStrictLoadingTestModel1::create();

        $models = EloquentStrictLoadingTestModel1::with('modelTwos')->get();

        $this->assertInstanceOf(Collection::class, $models[0]->modelTwos);
    }

    public function testStrictModeDoesntThrowAnExceptionOnLazyEagerLoading(): void
    {
        EloquentStrictLoadingTestModel1::create();
        EloquentStrictLoadingTestModel1::create();

        $models = EloquentStrictLoadingTestModel1::get();

        $models->load('modelTwos');

        $this->assertInstanceOf(Collection::class, $models[0]->modelTwos);
    }

    // REMOVED: testStrictModeDoesntThrowAnExceptionOnSingleModelLoading - reading a relation never queries in
    // Hypervel, for a single model as for a list.

    public function testASingleModelThrowsOnARelationThatIsNotLoaded(): void
    {
        $model = EloquentStrictLoadingTestModel1::find(EloquentStrictLoadingTestModel1::create()->id);

        $this->assertFalse($model->relationLoaded('modelTwos'));
        $this->expectExceptionObject(new LazyLoadingViolationException($model, 'modelTwos'));

        $model->modelTwos;
    }

    public function testASingleModelReadsARelationAfterLoadingIt(): void
    {
        $model = EloquentStrictLoadingTestModel1::find(EloquentStrictLoadingTestModel1::create()->id);
        EloquentStrictLoadingTestModel2::create(['model_1_id' => $model->id]);

        $this->assertCount(1, $model->modelTwos()->get());
        $this->assertFalse($model->relationLoaded('modelTwos'));

        $this->assertCount(1, $model->load('modelTwos')->modelTwos);
        $this->assertCount(1, EloquentStrictLoadingTestModel1::with('modelTwos')->find($model->id)->modelTwos);
    }

    #[TestWith(['isset'])]
    #[TestWith(['offsetExists'])]
    #[TestWith(['offsetGet'])]
    public function testCheckingOrReadingARelationThatIsNotLoadedThroughArrayAccessThrows(string $read): void
    {
        $model = EloquentStrictLoadingTestModel1::find(EloquentStrictLoadingTestModel1::create()->id);

        $this->expectExceptionObject(new LazyLoadingViolationException($model, 'modelTwos'));

        match ($read) {
            'isset' => isset($model->modelTwos),
            'offsetExists' => isset($model['modelTwos']),
            'offsetGet' => $model['modelTwos'],
        };
    }

    public function testStrictModeThrowsAnExceptionOnLazyLoadingInRelations(): void
    {
        $this->expectException(LazyLoadingViolationException::class);
        $this->expectExceptionMessageIsOrContains('is not loaded');

        $model1 = EloquentStrictLoadingTestModel1::create();
        EloquentStrictLoadingTestModel2::create(['model_1_id' => $model1->id]);
        EloquentStrictLoadingTestModel2::create(['model_1_id' => $model1->id]);

        $models = EloquentStrictLoadingTestModel1::with('modelTwos')->get();

        $models[0]->modelTwos[0]->modelThrees;
    }

    // REMOVED: testStrictModeWithCustomCallbackOnLazyLoading and testStrictModeWithOverriddenHandlerOnLazyLoading -
    // a relation that is not loaded always throws in Hypervel, and nothing can take the exception's place.

    // REMOVED: testStrictModeDoesntThrowAnExceptionOnManuallyMadeModel and
    // testStrictModeDoesntThrowAnExceptionOnRecentlyCreatedModel - a model that is not stored, or was just
    // created, does not query for a relation either.

    public function testAModelThatIsNotStoredThrowsOnARelationThatIsNotLoaded(): void
    {
        $model = new EloquentStrictLoadingTestModel1;

        $this->expectExceptionObject(new LazyLoadingViolationException($model, 'modelTwos'));

        $model->modelTwos;
    }

    public function testAModelThatIsNotStoredReadsARelationSetOnIt(): void
    {
        $model = (new EloquentStrictLoadingTestModel1)->setRelation('modelTwos', new Collection);

        $model->modelTwos->push(new EloquentStrictLoadingTestModel2);

        $this->assertCount(1, $model->modelTwos);
    }

    public function testARecentlyCreatedModelThrowsOnARelationThatIsNotLoaded(): void
    {
        $model = EloquentStrictLoadingTestModel1::create();

        $this->expectExceptionObject(new LazyLoadingViolationException($model, 'modelTwos'));

        $model->modelTwos;
    }

    public function testStrictModeThrowsAnExceptionOnLazyLoadingWithCursor(): void
    {
        $this->expectException(LazyLoadingViolationException::class);
        $this->expectExceptionMessageIsOrContains('is not loaded');

        EloquentStrictLoadingTestModel1::create();

        foreach (EloquentStrictLoadingTestModel1::cursor() as $model) {
            $model->modelTwos;
        }
    }

    // REMOVED: testModelPreventsLazyLoadingWhenGlobalPreventionIsDisabled - there is no switch to disable.
}

class EloquentStrictLoadingTestModel1 extends Model
{
    protected ?string $table = 'test_model1';

    public bool $timestamps = false;

    protected array $guarded = [];

    public function modelTwos(): HasMany
    {
        return $this->hasMany(EloquentStrictLoadingTestModel2::class, 'model_1_id');
    }
}

class EloquentStrictLoadingTestModel2 extends Model
{
    protected ?string $table = 'test_model2';

    public bool $timestamps = false;

    protected array $guarded = [];

    public function modelThrees(): HasMany
    {
        return $this->hasMany(EloquentStrictLoadingTestModel3::class, 'model_2_id');
    }
}

class EloquentStrictLoadingTestModel3 extends Model
{
    protected ?string $table = 'test_model3';

    public bool $timestamps = false;

    protected array $guarded = [];
}
