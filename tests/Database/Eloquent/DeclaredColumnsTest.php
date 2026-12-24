<?php

declare(strict_types=1);

namespace Hypervel\Tests\Database\Eloquent\DeclaredColumnsTest;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Countable;
use DateTimeInterface;
use Error;
use Hypervel\Contracts\Database\Eloquent\Castable;
use Hypervel\Contracts\Database\Eloquent\CastsAttributes;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Casts\AsCollection;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\Cast;
use Hypervel\Database\Eloquent\Columns\ColumnMap;
use Hypervel\Database\Eloquent\Columns\Concerns\SoftDeleteColumns;
use Hypervel\Database\Eloquent\Columns\Concerns\TimestampColumns;
use Hypervel\Database\Eloquent\Columns\DatabaseDefault;
use Hypervel\Database\Eloquent\Columns\DatabaseGenerated;
use Hypervel\Database\Eloquent\Columns\DateOnly;
use Hypervel\Database\Eloquent\Columns\Decimal;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\Pivot;
use Hypervel\Database\Eloquent\SoftDeletes;
use Hypervel\Support\CarbonImmutable as FrameworkCarbonImmutable;
use Hypervel\Support\Collection;
use Hypervel\Tests\TestCase;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Traversable;

class DeclaredColumnsTest extends TestCase
{
    public function testTheMapHoldsWhatTheColumnsClassDeclares(): void
    {
        $map = ColumnMap::fromClass(ArticleColumns::class);

        $this->assertEquals([
            'score' => ColumnMap::FLOAT,
            'id' => ColumnMap::INT,
            'title' => ColumnMap::STRING,
            'is_draft' => ColumnMap::BOOL,
            'options' => ColumnMap::JSON,
            'price' => ColumnMap::DECIMAL,
            'status' => ColumnMap::STRING_ENUM,
            'priority' => ColumnMap::INT_ENUM,
            'mood' => ColumnMap::CAST,
            'tags' => ColumnMap::CAST,
            'subject_id' => ColumnMap::ID,
            'published_at' => ColumnMap::DATETIME,
            'reviewed_on' => ColumnMap::DATE,
            'slug' => ColumnMap::STRING,
            'views' => ColumnMap::INT,
            'created_at' => ColumnMap::DATETIME,
            'updated_at' => ColumnMap::DATETIME,
            'deleted_at' => ColumnMap::DATETIME,
        ], $map->kinds);

        $this->assertSame(['price' => 2], $map->scales);
        $this->assertSame(['status' => Status::class, 'priority' => Priority::class], $map->enums);
        $this->assertSame(['views'], $map->databaseDefaults);
        $this->assertSame(['slug'], $map->databaseGenerated);
        $this->assertTrue($map->nullable['subject_id']);
        $this->assertTrue($map->nullable['deleted_at']);
        $this->assertFalse($map->nullable['title']);

        $this->assertEquals([
            'score' => 'float',
            'id' => 'int',
            'title' => 'string',
            'is_draft' => 'bool',
            'options' => 'array',
            'price' => 'decimal:2',
            'status' => Status::class,
            'priority' => Priority::class,
            'mood' => Mood::class,
            'tags' => AsCollection::class . ':' . Collection::class,
            'published_at' => 'datetime',
            'reviewed_on' => 'date',
            'slug' => 'string',
            'views' => 'int',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ], $map->casts);
    }

    public function testTheMapNamesTheTypeEachColumnAccepts(): void
    {
        $map = ColumnMap::fromClass(ArticleColumns::class);

        $this->assertSame('int', $map->acceptedType('id'));
        $this->assertSame('string', $map->acceptedType('price'));
        $this->assertSame('array', $map->acceptedType('options'));
        $this->assertSame(Status::class, $map->acceptedType('status'));
        $this->assertSame('int|string', $map->acceptedType('subject_id'));
        $this->assertSame(DateTimeInterface::class, $map->acceptedType('reviewed_on'));
    }

    public function testAColumnsClassCannotBeInstantiated(): void
    {
        $this->expectException(Error::class);

        new ArticleColumns; // @phpstan-ignore new.privateConstructor (the call is what the test rejects)
    }

    /**
     * @param class-string $columns
     */
    #[DataProvider('invalidColumnsClasses')]
    public function testInvalidDeclarationsAreRejected(string $columns, string $message): void
    {
        try {
            ColumnMap::fromClass($columns);
            $this->fail("[{$columns}] should have been rejected.");
        } catch (LogicException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }

    /**
     * @return array<string, array{class-string, string}>
     */
    public static function invalidColumnsClasses(): array
    {
        return [
            'not a columns class' => [NotColumns::class, 'must extend [' . Columns::class . ']'],
            'protected property' => [ProtectedColumns::class, 'The column [name] on [' . ProtectedColumns::class . '] must be a public, non-static property without a default value.'],
            'static property' => [StaticColumns::class, 'The column [name] on [' . StaticColumns::class . '] must be a public, non-static property'],
            'default value' => [DefaultedColumns::class, 'Default values belong in the model\'s $attributes property.'],
            'no type' => [UntypedColumns::class, 'The column [name] on [' . UntypedColumns::class . '] must declare one type'],
            'union type' => [UnionColumns::class, 'must declare one type, or [int|string] for an identifier that holds either.'],
            'intersection in an identifier union' => [IntersectionUnionColumns::class, 'must declare one type, or [int|string] for an identifier that holds either.'],
            'two markers' => [TwoMarkerColumns::class, 'can have only one of #[Cast], #[Decimal] and #[DateOnly].'],
            'cast names a type' => [TypedCastColumns::class, 'The [int] cast on the column [votes] of [' . TypedCastColumns::class . '] is declared by the property\'s type'],
            'cast names a type in another case' => [UppercaseCastColumns::class, 'The [DateTime] cast on the column [seen_at]'],
            'cast names an enum' => [EnumCastColumns::class, 'The [' . Status::class . '] cast on the column [status] of [' . EnumCastColumns::class . '] is declared by the property\'s type'],
            'cast names a decimal' => [DecimalCastColumns::class, 'The [decimal:2] cast on the column [price]'],
            'decimal that is not a string' => [FloatDecimalColumns::class, 'The #[Decimal] column [price] on [' . FloatDecimalColumns::class . '] must be a string'],
            'date-only that is not a date' => [StringDateColumns::class, 'The #[DateOnly] column [born_on] on [' . StringDateColumns::class . '] must be typed as [' . CarbonImmutable::class . ']'],
            'mutable date' => [MutableDateColumns::class, 'needs a #[Cast] for its [' . Carbon::class . '] type. Dates are typed as [' . CarbonImmutable::class . ']'],
            'enum without values' => [UnitEnumColumns::class, 'The enum column [suit] on [' . UnitEnumColumns::class . '] must be a backed enum'],
            'two database markers' => [TwoDatabaseMarkerColumns::class, 'can have only one of #[DatabaseDefault] and #[DatabaseGenerated].'],
        ];
    }

    /**
     * @param class-string<Model> $model
     */
    #[DataProvider('unsuitableModels')]
    public function testModelsThatRepeatWhatTheirColumnsDeclareAreRejected(string $model, string $message): void
    {
        try {
            new $model;
            $this->fail("[{$model}] should have been rejected.");
        } catch (LogicException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }

    /**
     * @return array<string, array{class-string<Model>, string}>
     */
    public static function unsuitableModels(): array
    {
        return [
            'casts property' => [CastsPropertyModel::class, 'The $casts property is not supported on [' . CastsPropertyModel::class . '], which declares its columns. Declare each column\'s type on [' . PlainColumns::class . '] instead.'],
            'casts method' => [CastsMethodModel::class, 'The casts() method is not supported on [' . CastsMethodModel::class . ']'],
            'key type property' => [KeyTypeModel::class, 'The $keyType property is not supported on [' . KeyTypeModel::class . '], which declares its columns. The declared type of the key column is the key type.'],
            'refreshes property' => [RefreshesModel::class, 'The $refreshes property is not supported on [' . RefreshesModel::class . '], which declares its columns. Mark each column with #[DatabaseGenerated] instead.'],
            'conversion override' => [OverridingModel::class, 'Overriding getCasts() is not supported on [' . OverridingModel::class . '], which declares its columns. Use a cast class or an accessor instead.'],
            'nullable key' => [NullableKeyModel::class, 'The key column [id] on [' . NullableKeyColumns::class . '] must be declared as an int or a string that is not nullable.'],
            'missing key' => [MissingKeyModel::class, 'The model [' . MissingKeyModel::class . '] has the key [code], so [' . PlainColumns::class . '] must declare it. Set $primaryKey to null on a model without a key.'],
            'float key' => [FloatKeyModel::class, 'The key column [id] on [' . FloatKeyColumns::class . '] must be declared as an int or a string'],
            'missing timestamps' => [UntimedModel::class, 'uses timestamps, so [' . PlainColumns::class . '] must declare [created_at] as a date. Use the [' . TimestampColumns::class . '] trait there, or set $timestamps to false on the model.'],
            'missing soft delete column' => [SoftDeletingModel::class, 'uses soft deletes, so [' . PlainColumns::class . '] must declare [deleted_at] as a nullable date. Use the [' . SoftDeleteColumns::class . '] trait there.'],
        ];
    }

    public function testModelsThatLeaveTheirColumnsToTheColumnsClassAreAccepted(): void
    {
        $this->assertTrue(PlainModel::declaresColumns());
        $this->assertSame('int', (new PlainModel)->getKeyType());
        $this->assertTrue((new PlainModel)->getIncrementing());

        $this->assertSame('string', (new TextKeyModel)->getKeyType());
        $this->assertFalse((new TextKeyModel)->getIncrementing());

        // A pivot settles its timestamp columns on each instance, so its class need not declare them,
        // and it is found by its foreign keys, so it need not declare a key.
        $this->assertTrue(KeylessPivot::declaresColumns());
        $this->assertInstanceOf(KeylessPivot::class, new KeylessPivot);

        $this->assertNull((new KeylessModel)->getKey());

        $this->assertFalse(UndeclaredModel::declaresColumns());
    }
}

enum Status: string
{
    case Draft = 'draft';
}

enum Priority: int
{
    case High = 1;
}

enum Suit
{
    case Hearts;
}

enum Mood: string implements Castable
{
    case Calm = 'calm';

    public static function castUsing(array $arguments): CastsAttributes
    {
        return new class implements CastsAttributes {
            public function get(Model $model, string $key, mixed $value, array $attributes): ?Mood
            {
                return $value === null ? null : Mood::from($value);
            }

            public function set(Model $model, string $key, mixed $value, array $attributes): ?string
            {
                return $value?->value;
            }
        };
    }
}

class BaseArticleColumns extends Columns
{
    public float $score;
}

class ArticleColumns extends BaseArticleColumns
{
    use SoftDeleteColumns;
    use TimestampColumns;

    public int $id;

    public string $title;

    public bool $is_draft;

    public ?array $options;

    #[Decimal(2)]
    public string $price;

    public Status $status;

    public Priority $priority;

    public Mood $mood;

    #[Cast(AsCollection::class, Collection::class)]
    public Collection $tags;

    public int|string|null $subject_id;

    public FrameworkCarbonImmutable $published_at;

    #[DateOnly]
    public ?CarbonImmutable $reviewed_on;

    #[DatabaseGenerated]
    public string $slug;

    #[DatabaseDefault]
    public int $views;
}

class NotColumns
{
    public int $id;
}

class ProtectedColumns extends Columns
{
    protected string $name;
}

class StaticColumns extends Columns
{
    public static string $name;
}

class DefaultedColumns extends Columns
{
    public string $name = 'Taylor';
}

class UntypedColumns extends Columns
{
    public $name;
}

class UnionColumns extends Columns
{
    public int|float $amount;
}

class IntersectionUnionColumns extends Columns
{
    public (Countable&Traversable)|int|string $owner_id;
}

class TwoMarkerColumns extends Columns
{
    #[Decimal(2)]
    #[Cast('encrypted')]
    public string $price;
}

class TypedCastColumns extends Columns
{
    #[Cast('int')]
    public int $votes;
}

class UppercaseCastColumns extends Columns
{
    #[Cast('DateTime')]
    public CarbonImmutable $seen_at;
}

class EnumCastColumns extends Columns
{
    #[Cast(Status::class)]
    public Status $status;
}

class DecimalCastColumns extends Columns
{
    #[Cast('decimal:2')]
    public string $price;
}

class FloatDecimalColumns extends Columns
{
    #[Decimal(2)]
    public float $price;
}

class StringDateColumns extends Columns
{
    #[DateOnly]
    public string $born_on;
}

class MutableDateColumns extends Columns
{
    public Carbon $born_at;
}

class UnitEnumColumns extends Columns
{
    public Suit $suit;
}

class TwoDatabaseMarkerColumns extends Columns
{
    #[DatabaseDefault]
    #[DatabaseGenerated]
    public int $votes;
}

class PlainColumns extends Columns
{
    public int $id;

    public string $name;
}

class KeylessColumns extends Columns
{
    public string $name;
}

class NullableKeyColumns extends Columns
{
    public ?int $id;
}

class FloatKeyColumns extends Columns
{
    public float $id;
}

class TextKeyColumns extends Columns
{
    public string $id;
}

#[UseColumns(PlainColumns::class)]
class PlainModel extends Model
{
    public bool $timestamps = false;
}

#[UseColumns(TextKeyColumns::class)]
class TextKeyModel extends Model
{
    public bool $timestamps = false;
}

#[UseColumns(KeylessColumns::class)]
class KeylessPivot extends Pivot
{
}

#[UseColumns(KeylessColumns::class)]
class KeylessModel extends Model
{
    protected ?string $primaryKey = null;

    public bool $incrementing = false;

    public bool $timestamps = false;
}

class UndeclaredModel extends Model
{
}

#[UseColumns(PlainColumns::class)]
class CastsPropertyModel extends PlainModel
{
    protected array $casts = ['name' => 'string'];
}

#[UseColumns(PlainColumns::class)]
class CastsMethodModel extends PlainModel
{
    protected function casts(): array
    {
        return [];
    }
}

#[UseColumns(PlainColumns::class)]
class KeyTypeModel extends PlainModel
{
    protected string $keyType = 'int';
}

#[UseColumns(PlainColumns::class)]
class RefreshesModel extends PlainModel
{
    protected array $refreshes = ['name'];
}

#[UseColumns(PlainColumns::class)]
class OverridingModel extends PlainModel
{
    public function getCasts(): array
    {
        return parent::getCasts();
    }
}

#[UseColumns(NullableKeyColumns::class)]
class NullableKeyModel extends Model
{
    public bool $timestamps = false;
}

#[UseColumns(FloatKeyColumns::class)]
class FloatKeyModel extends Model
{
    public bool $timestamps = false;
}

#[UseColumns(PlainColumns::class)]
class MissingKeyModel extends Model
{
    protected ?string $primaryKey = 'code';

    public bool $timestamps = false;
}

#[UseColumns(PlainColumns::class)]
class UntimedModel extends Model
{
}

#[UseColumns(PlainColumns::class)]
class SoftDeletingModel extends PlainModel
{
    use SoftDeletes;
}
