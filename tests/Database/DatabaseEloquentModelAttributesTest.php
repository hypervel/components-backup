<?php

declare(strict_types=1);

namespace Hypervel\Tests\Database\DatabaseEloquentModelAttributesTest;

use Closure;
use Hypervel\Database\Capsule\Manager as DB;
use Hypervel\Database\Eloquent\Attributes\Appends;
use Hypervel\Database\Eloquent\Attributes\CollectedBy;
use Hypervel\Database\Eloquent\Attributes\Connection;
use Hypervel\Database\Eloquent\Attributes\DateFormat;
use Hypervel\Database\Eloquent\Attributes\Fillable;
use Hypervel\Database\Eloquent\Attributes\Guarded;
use Hypervel\Database\Eloquent\Attributes\Hidden;
use Hypervel\Database\Eloquent\Attributes\ObservedBy;
use Hypervel\Database\Eloquent\Attributes\Refreshes;
use Hypervel\Database\Eloquent\Attributes\RouteKey;
use Hypervel\Database\Eloquent\Attributes\ScopedBy;
use Hypervel\Database\Eloquent\Attributes\Table;
use Hypervel\Database\Eloquent\Attributes\Touches;
use Hypervel\Database\Eloquent\Attributes\Unguarded;
use Hypervel\Database\Eloquent\Attributes\UseEloquentBuilder;
use Hypervel\Database\Eloquent\Attributes\Visible;
use Hypervel\Database\Eloquent\Attributes\WithoutIncrementing;
use Hypervel\Database\Eloquent\Attributes\WithoutTimestamps;
use Hypervel\Database\Eloquent\Builder;
use Hypervel\Database\Eloquent\Collection;
use Hypervel\Database\Eloquent\Factories\Factory;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\MorphPivot;
use Hypervel\Database\Eloquent\Relations\Pivot;
use Hypervel\Database\Eloquent\Scope;
use Hypervel\Database\Schema\Blueprint;
use Hypervel\Tests\TestCase;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use ReflectionClass;
use UnitEnum;

use function serialize;
use function unserialize;

class DatabaseEloquentModelAttributesTest extends TestCase
{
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

        Model::clearBootedModels();
    }

    // REMOVED: Table and primary key attributes. Model settings are inherited independently as properties.

    #[DataProvider('unsupportedModelSettings')]
    public function testUnsupportedModelSettingsNameTheirReplacement(Closure $create, string $replacement): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($replacement);

        $create();
    }

    /**
     * Provide model declarations that would otherwise be silently ignored.
     */
    public static function unsupportedModelSettings(): array
    {
        return [
            'Table' => [static fn () => new class extends ModelWithTableDeclaration {}, '$table'],
            'attribute whose class does not exist' => [static fn () => new #[ObservdBy] class extends Model {}, 'The attribute #[' . __NAMESPACE__ . '\ObservdBy] on [' . Model::class . '@anonymous'], // @phpstan-ignore attribute.notFound (The test asserts that an attribute whose class does not exist is rejected.)
            'trait attribute whose class does not exist' => [static fn () => new class extends Model {
                use ScopesByTenant;
            }, 'The attribute #[' . __NAMESPACE__ . '\ScopdBy] on [' . ScopesByTenant::class . '] names a class that does not exist. Check its use line and its spelling.'],
            'Connection' => [static fn () => new #[Connection] class extends Model {}, '$connection'], // @phpstan-ignore attribute.notFound (The test asserts that this removed attribute is rejected.)
            'DateFormat' => [static fn () => new #[DateFormat] class extends Model {}, '$dateFormat'], // @phpstan-ignore attribute.notFound (The test asserts that this removed attribute is rejected.)
            'WithoutIncrementing' => [static fn () => new #[WithoutIncrementing] class extends Model {}, '$incrementing'], // @phpstan-ignore attribute.notFound (The test asserts that this removed attribute is rejected.)
            'WithoutTimestamps' => [static fn () => new #[WithoutTimestamps] class extends Model {}, '$timestamps'], // @phpstan-ignore attribute.notFound (The test asserts that this removed attribute is rejected.)
            'Fillable' => [static fn () => new #[Fillable] class extends Model {}, '$fillable'], // @phpstan-ignore attribute.notFound (The test asserts that this removed attribute is rejected.)
            'Guarded' => [static fn () => new #[Guarded] class extends Model {}, '$guarded'], // @phpstan-ignore attribute.notFound (The test asserts that this removed attribute is rejected.)
            'Unguarded' => [static fn () => new #[Unguarded] class extends Model {}, '$guarded'], // @phpstan-ignore attribute.notFound (The test asserts that this removed attribute is rejected.)
            'Hidden' => [static fn () => new class extends Model {
                use HidesPassword;
            }, '$hidden'],
            'Visible' => [static fn () => new #[Visible] class extends Model {}, 'List the attributes to leave out in the $hidden property'], // @phpstan-ignore attribute.notFound (The test asserts that this removed attribute is rejected.)
            'visible' => [static fn () => new class extends Model {
                protected array $visible = ['name'];
            }, 'The $visible property'],
            'preventsLazyLoading' => [static fn () => new class extends Model {
                public bool $preventsLazyLoading = false;
            }, 'The $preventsLazyLoading property'],
            'observables' => [static fn () => new class extends Model {
                protected array $observables = ['archived'];
            }, 'The $observables property'],
            'broadcastConnection' => [static fn () => new class extends Model {
                public ?string $broadcastConnection = 'redis';
            }, 'The $broadcastConnection property'],
            'broadcastQueue' => [static fn () => new class extends Model {
                public ?string $broadcastQueue = 'broadcasts';
            }, 'The $broadcastQueue property'],
            'broadcastAfterCommit' => [static fn () => new class extends Model {
                public bool $broadcastAfterCommit = true;
            }, 'The $broadcastAfterCommit property'],
            'Appends' => [static fn () => new #[Appends] class extends Model {}, 'Put #[Appended] on each accessor method instead.'], // @phpstan-ignore attribute.notFound (The test asserts that this removed attribute is rejected.)
            'Touches' => [static fn () => new #[Touches] class extends Model {}, 'Put #[Touches] on each relation method instead.'], // @phpstan-ignore attribute.target (The test asserts that the method marker is rejected on a class.)
            'Refreshes' => [static fn () => new #[Refreshes] class extends Model {}, '$refreshes'], // @phpstan-ignore attribute.notFound (The test asserts that this removed attribute is rejected.)
            'RouteKey' => [static fn () => new #[RouteKey] class extends Model {}, 'There is no route model binding'], // @phpstan-ignore attribute.notFound (The test asserts that this removed attribute is rejected.)
            'builder' => [static fn () => new class extends Model {
                protected static string $builder = Builder::class;
            }, '#[UseEloquentBuilder]'],
            'collection' => [static fn () => new class extends Model {
                protected static string $collectionClass = Collection::class;
            }, '#[CollectedBy]'],
            'factory' => [static fn () => new class extends Model {
                protected static string $factory = Factory::class;
            }, 'Use #[UseFactory] instead.'],
            'builder attribute naming another kind of class' => [static fn () => new #[UseEloquentBuilder(Model::class)] class extends Model {}, 'names [' . Model::class . '], which must be [' . Builder::class . '] or a class that extends it and can be built.'],
            'builder attribute naming a class that cannot be built' => [static fn () => new #[UseEloquentBuilder(AbstractAttributeTestBuilder::class)] class extends Model {}, 'names [' . AbstractAttributeTestBuilder::class . '], which must be [' . Builder::class . '] or a class that extends it and can be built.'],
            'collection attribute naming another kind of class' => [static fn () => new #[CollectedBy(Model::class)] class extends Model {}, 'names [' . Model::class . '], which must be [' . Collection::class . '] or a class that extends it and can be built.'],
            'scope attribute naming a class that is not a scope' => [static fn () => new #[ScopedBy(Model::class)] class extends Model {}, 'names [' . Model::class . '], which must be a class that implements [' . Scope::class . '].'],
            'observer attribute naming a class that does not exist' => [static fn () => new #[ObservedBy('App\Observers\MissingObserver')] class extends Model {}, 'names [App\Observers\MissingObserver], which must be a class that exists.'],
        ];
    }

    public function testPrimaryKeyCanBeDisabledByPropertyOrSetter(): void
    {
        $model = new ModelWithoutPrimaryKey;

        $this->assertFalse($model->hasPrimaryKey());
        $this->assertFalse($model->getIncrementing());
        $this->assertNull($model->getKey());
        $this->assertSame([], $model->getCasts());

        $model->setKeyName('id');
        $this->assertTrue($model->hasPrimaryKey());
        $this->assertSame('id', $model->getKeyName());
        $this->assertSame(['id' => 'int'], $model->getCasts());

        $model->setKeyName(null);
        $this->assertFalse($model->hasPrimaryKey());
        $this->assertSame([], $model->getCasts());
    }

    public function testIncrementingUsesTheOverriddenKeyName(): void
    {
        $keyed = new class extends Model {
            /**
             * Get the primary key for the model.
             */
            public function getKeyName(): string
            {
                return 'row_id';
            }
        };

        $this->assertTrue($keyed->getIncrementing());
        $this->assertSame(['row_id' => 'int'], $keyed->getCasts());
    }

    public function testKeylessModelsCanBeInsertedAndRetrieved(): void
    {
        DB::schema()->create('keyless_records', function (Blueprint $table): void {
            $table->string('name');
        });

        $model = new ModelWithoutPrimaryKey;
        $model->setTable('keyless_records');
        $model->timestamps = false;
        $model->name = 'Taylor';

        $model->save();
        $this->assertTrue($model->exists);
        $this->assertNull($model->getKey());
        $this->assertSame(['name' => 'Taylor'], $model->getAttributes());
        $this->assertSame(['name' => 'Taylor'], $model->newQuery()->first()->toArray());

        $another = $model->replicate();
        $another->setTable('keyless_records');
        $another->timestamps = false;
        $another->name = 'Abigail';

        $this->assertTrue($another->saveOrIgnore());
        $this->assertSame(['Taylor', 'Abigail'], $model->newQuery()->pluck('name')->all());
    }

    #[TestWith(['save'])]
    #[TestWith(['refresh'])]
    #[TestWith(['delete'])]
    #[TestWith(['getKeyName'])]
    public function testKeylessModelsRejectOperationsRequiringAnIdentity(string $operation): void
    {
        $model = new ModelWithoutPrimaryKey;
        $model->timestamps = false;
        $model->exists = true;
        $model->name = 'Taylor';

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The [' . ModelWithoutPrimaryKey::class . '] model has no primary key.');

        $model->{$operation}();
    }

    public function testAKeylessModelCannotSupplyALookupKey(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The [' . ModelWithoutPrimaryKey::class . '] model has no primary key.');

        ModelWithTableAndTimestampsDisabled::query()->whereKey(new ModelWithoutPrimaryKey);
    }

    public function testKeylessModelsCanSupplyTheirOwnSaveKeys(): void
    {
        DB::schema()->create('keyless_records', function (Blueprint $table): void {
            $table->string('tenant');
            $table->string('name');
            $table->integer('visits');
        });

        DB::table('keyless_records')->insert([
            ['tenant' => 'first', 'name' => 'Taylor', 'visits' => 1],
            ['tenant' => 'second', 'name' => 'Taylor', 'visits' => 1],
        ]);

        $model = new class extends ModelWithoutPrimaryKey {
            protected ?string $table = 'keyless_records';

            public bool $timestamps = false;

            /**
             * Set the keys for a save update query.
             */
            protected function setKeysForSaveQuery(Builder $query): Builder
            {
                return $query->where('tenant', $this->tenant)->where('name', $this->name);
            }
        };

        $record = $model->newQuery()->where('tenant', 'first')->first();
        $record->visits = 2;

        $record->save();
        $this->assertSame(['first' => 2, 'second' => 1], DB::table('keyless_records')->pluck('visits', 'tenant')->all());
    }

    // REMOVED: Primary key and incrementing attribute precedence.

    public function testPivotCanEnableIncrementing(): void
    {
        $model = new PivotWithIncrementing;

        $this->assertTrue($model->getIncrementing());
    }

    public function testConnection(): void
    {
        $model = new ModelWithConnection;

        $this->assertSame('secondary', $model->getConnectionName());
    }

    public function testConnectionPropertyWithUnitEnum(): void
    {
        $model = new ModelWithUnitEnumConnection;

        $this->assertSame('secondary', $model->getConnectionName());
    }

    public function testConnectionPropertyWithBackedEnum(): void
    {
        $model = new ModelWithBackedEnumConnection;

        $this->assertSame('secondary', $model->getConnectionName());
    }

    public function testConnectionPropertyWithIntegerBackedEnum(): void
    {
        $model = new ModelWithIntegerBackedEnumConnection;

        $this->assertSame('0', $model->getConnectionName());
    }

    // REMOVED: Connection attribute precedence across model classes.

    public function testInheritedLocationPropertiesPreserveValuesAssignedDuringConstruction(): void
    {
        $initializedByTrait = new class extends ModelWithLocationProperties {
            use SetsRuntimeModelLocation;
        };

        $this->assertSame('runtime_table', $initializedByTrait->getTable());
        $this->assertSame('runtime_connection', $initializedByTrait->getConnectionName());

        $initializedByConstructor = new class extends ModelWithLocationProperties {
            /**
             * Set runtime configuration before initializing the model.
             */
            public function __construct(array $attributes = [])
            {
                $this->setTable('runtime_table');
                $this->setConnection('runtime_connection');

                parent::__construct($attributes);
            }
        };

        $this->assertSame('runtime_table', $initializedByConstructor->getTable());
        $this->assertSame('runtime_connection', $initializedByConstructor->getConnectionName());
    }

    // REMOVED: Timestamp, date format and mass assignment attributes.

    public function testGuardedPropertyIsInherited(): void
    {
        $model = new ModelExtendingGuardedParent;

        $this->assertSame(['id', 'secret'], $model->getGuarded());
    }

    public function testGuardedPropertyOnPivot(): void
    {
        $model = new GuardedPivot;

        $this->assertSame(['id', 'secret'], $model->getGuarded());
    }

    public function testGuardedPropertyOnMorphPivot(): void
    {
        $model = new GuardedMorphPivot;

        $this->assertSame(['id', 'secret'], $model->getGuarded());
    }

    // REMOVED: Guarded and Unguarded attributes on pivots.

    public function testPivotStaysUnguarded(): void
    {
        $model = new Pivot;

        $this->assertSame([], $model->getGuarded());
        $this->assertFalse($model->isGuarded('anything'));
    }

    public function testEmptyGuardedPropertyIsNotTreatedAsUnset(): void
    {
        $this->assertSame([], (new ModelWithEmptyGuardedProperty)->getGuarded());
    }

    public function testChildGuardedPropertyOverridesInheritedUnguardedProperty(): void
    {
        $model = new ModelWithGuardedPropertyExtendingUnguardedParent;
        $anonymousModel = new class extends UnguardedBaseModel {
            protected array $guarded = ['*'];
        };

        $this->assertSame(['*'], $model->getGuarded());
        $this->assertSame(['*'], $anonymousModel->getGuarded());
    }

    public function testChildUnguardedPropertyOverridesInheritedGuardedProperty(): void
    {
        $model = new ModelWithUnguardedPropertyExtendingGuardedParent;

        $this->assertSame([], $model->getGuarded());
    }

    public function testGuardSetBeforeParentConstructionOverridesTheDefault(): void
    {
        $this->assertSame(['runtime'], (new ModelWithPreParentGuardConfiguration)->getGuarded());
    }

    // REMOVED: Visibility, appended attributes and relationship settings from class attributes.

    public function testMergeFillableWorksWithProperty(): void
    {
        $model = new ModelWithFillableProperty;

        $this->assertSame(['name', 'email'], $model->getFillable());

        $model->mergeFillable(['phone']);

        $this->assertSame(['name', 'email', 'phone'], $model->getFillable());
    }

    // REMOVED: testMergeHiddenWorksWithProperty, testMergeHiddenWithEmptyArrayIsNoop,
    // testMergeVisibleWithEmptyArrayIsNoop, testSetHiddenOverridesProperty and
    // testTraitInitializerMergesVisibleWithProperty - a model cannot change what it hides in Hypervel,
    // and there is no $visible list.

    public function testMergeFillableWithEmptyArrayIsNoop(): void
    {
        $model = new ModelWithFillableProperty;
        $original = $model->getFillable();

        $result = $model->mergeFillable([]);

        $this->assertSame($model, $result);
        $this->assertSame($original, $model->getFillable());
    }

    public function testMergeAppendsWithEmptyArrayIsNoop(): void
    {
        $model = new ModelWithAppendsProperty;
        $original = $model->getAppends();

        $result = $model->mergeAppends([]);

        $this->assertSame($model, $result);
        $this->assertSame($original, $model->getAppends());
    }

    public function testSetFillableOverridesProperty(): void
    {
        $model = new ModelWithFillableProperty;

        $this->assertSame(['name', 'email'], $model->getFillable());

        $model->fillable(['only_this']);

        $this->assertSame(['only_this'], $model->getFillable());
    }

    // REMOVED: Timestamp attribute lookup when deciding whether to touch a model.

    public function testIsIgnoringTouchAfterModelIsConstructed(): void
    {
        new ModelWithTableAndTimestampsDisabled;

        $this->assertTrue(ModelWithTableAndTimestampsDisabled::isIgnoringTouch());
    }

    public function testCheckingForIgnoredTouchesPreservesTheTableAndTimestamps(): void
    {
        ModelWithTableAndTimestampsDisabled::isIgnoringTouch();

        $model = new ModelWithTableAndTimestampsDisabled;

        $this->assertSame('collision_table', $model->getTable());
        $this->assertFalse($model->usesTimestamps());
    }

    public function testCastsAreInitializedWhenAConstructorlessModelIsUnserialized(): void
    {
        $model = (new ReflectionClass(SerializableConfiguredModel::class))->newInstanceWithoutConstructor();

        $unserialized = unserialize(serialize($model));

        $this->assertInstanceOf(SerializableConfiguredModel::class, $unserialized);
        $this->assertSame('string', $unserialized->getCasts()['payload']);
    }

    public function testRuntimeModelConfigurationSurvivesSerialization(): void
    {
        SerializableConfiguredModel::$initializerRuns = 0;

        $model = new SerializableConfiguredModel;
        $model->guard(['*']);
        $model->fillable(['runtime_fillable']);
        $model->setAppends(['runtime_append']);
        $model->mergeCasts(['payload' => 'integer']);
        $model->setRawAttributes(['payload' => '42']);
        $model->replaceTouchedRelations([]);
        $model->timestamps = true;
        $model->setTable('runtime_table');
        $model->setConnection('default');
        $model->setKeyName('id');
        $model->setKeyType('int');
        $model->setIncrementing(true);
        $model->setDateFormat('Y-m-d');

        $unserialized = unserialize(serialize($model));

        $this->assertInstanceOf(SerializableConfiguredModel::class, $unserialized);
        $this->assertSame(['*'], $unserialized->getGuarded());
        $this->assertSame(['runtime_fillable'], $unserialized->getFillable());
        $this->assertSame(['runtime_append'], $unserialized->getAppends());
        $this->assertSame('integer', $unserialized->getCasts()['payload']);
        $this->assertSame(42, $unserialized->getAttribute('payload'));
        $this->assertSame([], $unserialized->getTouchedRelations());
        $this->assertTrue($unserialized->usesTimestamps());
        $this->assertSame('runtime_table', $unserialized->getTable());
        $this->assertSame('default', $unserialized->getConnectionName());
        $this->assertSame('id', $unserialized->getKeyName());
        $this->assertSame('int', $unserialized->getKeyType());
        $this->assertTrue($unserialized->getIncrementing());
        $this->assertSame('Y-m-d', $unserialized->getDateFormat());
        $this->assertSame(2, SerializableConfiguredModel::$initializerRuns);
    }

    public function testTraitInitializerMergesAppendsWithProperty(): void
    {
        $model = new ModelWithAppendsPropertyAndTrait;

        $this->assertEqualsCanonicalizing(['full_name', 'is_admin', 'url'], $model->getAppends());
    }

    public function testTraitInitializerMergesHiddenWithProperty(): void
    {
        $model = new ModelWithHiddenPropertyAndTrait;

        $this->assertEqualsCanonicalizing(['password', 'secret', 'api_token'], $model->getHidden());
    }

    public function testTraitInitializerMergesFillableWithProperty(): void
    {
        $model = new ModelWithFillablePropertyAndTrait;

        $this->assertEqualsCanonicalizing(['name', 'email', 'phone'], $model->getFillable());
    }

    // REMOVED: Model configuration attributes on traits and their precedence over properties.

    public function testClassAttributesAreNotResolvedAgainAfterClearingBootedModels(): void
    {
        $attribute = ModelWithAttributesResolvedOnce::builderAttribute();

        Model::clearBootedModels();
        $model = new ModelWithAttributesResolvedOnce;

        $this->assertSame($attribute, ModelWithAttributesResolvedOnce::builderAttribute());
        $this->assertInstanceOf(AttributesResolvedOnceBuilder::class, $model->newQuery());
    }
}

#[UseEloquentBuilder(AttributesResolvedOnceBuilder::class)]
class ModelWithAttributesResolvedOnce extends Model
{
    public static function builderAttribute(): ?UseEloquentBuilder
    {
        return static::resolveClassAttribute(UseEloquentBuilder::class);
    }
}

class AttributesResolvedOnceBuilder extends Builder
{
}

enum ConnectionUnitEnum
{
    case secondary;
}

enum ConnectionBackedEnum: string
{
    case Secondary = 'secondary';
}

enum ConnectionIntegerBackedEnum: int
{
    case Zero = 0;
}

#[Table('orders')] // @phpstan-ignore attribute.notFound (The test asserts that this removed attribute is rejected.)
class ModelWithTableDeclaration extends Model
{
}

#[Hidden('password')] // @phpstan-ignore attribute.notFound (The test asserts that this removed attribute is rejected.)
trait HidesPassword
{
}

#[ScopdBy] // @phpstan-ignore attribute.notFound (The test asserts that an attribute whose class does not exist is rejected.)
trait ScopesByTenant
{
}

class ModelWithoutPrimaryKey extends Model
{
    protected ?string $primaryKey = null;
}

class PivotWithIncrementing extends Pivot
{
    public bool $incrementing = true;
}

class ModelWithConnection extends Model
{
    protected UnitEnum|string|null $connection = 'secondary';
}

class ModelWithUnitEnumConnection extends Model
{
    protected UnitEnum|string|null $connection = ConnectionUnitEnum::secondary;
}

class ModelWithBackedEnumConnection extends Model
{
    protected UnitEnum|string|null $connection = ConnectionBackedEnum::Secondary;
}

class ModelWithIntegerBackedEnumConnection extends Model
{
    protected UnitEnum|string|null $connection = ConnectionIntegerBackedEnum::Zero;
}

trait SetsRuntimeModelLocation
{
    /**
     * Configure the model's table and connection during initialization.
     */
    protected function initializeSetsRuntimeModelLocation(): void
    {
        $this->setTable('runtime_table');
        $this->setConnection('runtime_connection');
    }
}

class ModelWithLocationProperties extends Model
{
    protected ?string $table = 'parent_table';

    protected UnitEnum|string|null $connection = 'secondary';
}

class ModelWithTableAndTimestampsDisabled extends Model
{
    protected ?string $table = 'collision_table';

    public bool $timestamps = false;
}

class ModelWithFillableProperty extends Model
{
    protected array $fillable = ['name', 'email'];
}

class ModelWithHiddenProperty extends Model
{
    protected array $hidden = ['password', 'secret'];
}

class ModelWithAppendsProperty extends Model
{
    protected array $appends = ['full_name', 'is_admin'];
}

class GuardedBaseModel extends Model
{
    protected array $guarded = ['id', 'secret'];
}

class ModelExtendingGuardedParent extends GuardedBaseModel
{
}

class ModelWithEmptyGuardedProperty extends Model
{
    protected array $guarded = [];
}

class GuardedPivot extends Pivot
{
    protected array $guarded = ['id', 'secret'];
}

class GuardedMorphPivot extends MorphPivot
{
    protected array $guarded = ['id', 'secret'];
}

class UnguardedBaseModel extends Model
{
    protected array $guarded = [];
}

class ModelWithGuardedPropertyExtendingUnguardedParent extends UnguardedBaseModel
{
    protected array $guarded = ['*'];
}

class ModelWithUnguardedPropertyExtendingGuardedParent extends GuardedBaseModel
{
    protected array $guarded = [];
}

class ModelWithPreParentGuardConfiguration extends UnguardedBaseModel
{
    /**
     * Create a new model instance.
     *
     * @param array<string, mixed> $attributes
     */
    public function __construct(array $attributes = [])
    {
        $this->guard(['runtime']);

        parent::__construct($attributes);
    }
}

trait AddsUrlAppend
{
    /**
     * Append the URL attribute.
     */
    protected function initializeAddsUrlAppend(): void
    {
        $this->mergeAppends(['url']);
    }
}

trait AddsApiTokenHidden
{
    /**
     * Hide the API token attribute.
     */
    protected function initializeAddsApiTokenHidden(): void
    {
        $this->hidden[] = 'api_token';
    }
}

trait AddsPhoneFillable
{
    /**
     * Make the phone attribute fillable.
     */
    protected function initializeAddsPhoneFillable(): void
    {
        $this->mergeFillable(['phone']);
    }
}

class ModelWithAppendsPropertyAndTrait extends ModelWithAppendsProperty
{
    use AddsUrlAppend;
}

class ModelWithHiddenPropertyAndTrait extends ModelWithHiddenProperty
{
    use AddsApiTokenHidden;
}

class ModelWithFillablePropertyAndTrait extends ModelWithFillableProperty
{
    use AddsPhoneFillable;
}

trait CountsModelInitializations
{
    protected function initializeCountsModelInitializations(): void
    {
        ++static::$initializerRuns;
    }
}

abstract class AbstractAttributeTestBuilder extends Builder
{
}

class SerializableConfiguredModel extends Model
{
    use CountsModelInitializations;

    public static int $initializerRuns = 0;

    protected ?string $table = 'configured_table';

    protected ?string $primaryKey = 'uuid';

    protected string $keyType = 'string';

    public bool $incrementing = false;

    public bool $timestamps = false;

    protected UnitEnum|string|null $connection = 'secondary';

    protected ?string $dateFormat = 'U';

    protected array $fillable = ['class_fillable'];

    protected array $guarded = [];

    protected array $hidden = ['class_hidden'];

    protected array $appends = ['class_append'];

    protected array $touches = ['class_touch'];

    /**
     * Replace the touched relationships.
     *
     * @param array<int, string> $relations
     */
    public function replaceTouchedRelations(array $relations): void
    {
        $this->touches = $relations;
    }

    /**
     * Get the model's casts.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['payload' => 'string'];
    }
}
