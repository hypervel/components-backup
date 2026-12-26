<?php

declare(strict_types=1);

namespace Hypervel\Tests\Database\Eloquent\DeclaredColumnsTest;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Closure;
use Countable;
use DateTimeInterface;
use Error;
use Hypervel\Contracts\Database\Eloquent\Castable;
use Hypervel\Contracts\Database\Eloquent\CastsAttributes;
use Hypervel\Contracts\Database\Eloquent\CastsInboundAttributes;
use Hypervel\Database\BinaryParameter;
use Hypervel\Database\Eloquent\Attributes\Appended;
use Hypervel\Database\Eloquent\Attributes\Touches;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Casts\ArrayObject;
use Hypervel\Database\Eloquent\Casts\AsArrayObject;
use Hypervel\Database\Eloquent\Casts\AsBinary;
use Hypervel\Database\Eloquent\Casts\AsCollection;
use Hypervel\Database\Eloquent\Casts\AsEncryptedArrayObject;
use Hypervel\Database\Eloquent\Casts\AsEncryptedCollection;
use Hypervel\Database\Eloquent\Casts\AsFluent;
use Hypervel\Database\Eloquent\Casts\AsHtmlString;
use Hypervel\Database\Eloquent\Casts\AsStringable;
use Hypervel\Database\Eloquent\Casts\AsUri;
use Hypervel\Database\Eloquent\Casts\Attribute;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\Binary;
use Hypervel\Database\Eloquent\Columns\BinaryUlid;
use Hypervel\Database\Eloquent\Columns\BinaryUuid;
use Hypervel\Database\Eloquent\Columns\Cast;
use Hypervel\Database\Eloquent\Columns\ColumnMap;
use Hypervel\Database\Eloquent\Columns\CreatedAt;
use Hypervel\Database\Eloquent\Columns\DatabaseDefault;
use Hypervel\Database\Eloquent\Columns\DatabaseGenerated;
use Hypervel\Database\Eloquent\Columns\DateOnly;
use Hypervel\Database\Eloquent\Columns\Decimal;
use Hypervel\Database\Eloquent\Columns\DeletedAt;
use Hypervel\Database\Eloquent\Columns\Encrypted;
use Hypervel\Database\Eloquent\Columns\Fillable;
use Hypervel\Database\Eloquent\Columns\Hashed;
use Hypervel\Database\Eloquent\Columns\Hidden;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Columns\Ulid;
use Hypervel\Database\Eloquent\Columns\UpdatedAt;
use Hypervel\Database\Eloquent\Columns\Uuid;
use Hypervel\Database\Eloquent\Concerns\HasUuids;
use Hypervel\Database\Eloquent\Factories\Factory;
use Hypervel\Database\Eloquent\Factories\HasFactory;
use Hypervel\Database\Eloquent\MassAssignmentException;
use Hypervel\Database\Eloquent\MissingAttributeException;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Relations\BelongsTo;
use Hypervel\Database\Eloquent\Relations\Pivot;
use Hypervel\Database\Eloquent\SoftDeletes;
use Hypervel\Encryption\Encrypter;
use Hypervel\Support\CarbonImmutable as FrameworkCarbonImmutable;
use Hypervel\Support\Collection;
use Hypervel\Support\Fluent;
use Hypervel\Support\HtmlString;
use Hypervel\Support\Str;
use Hypervel\Support\Stringable;
use Hypervel\Support\Uri;
use Hypervel\Tests\TestCase;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use stdClass;
use Symfony\Component\Uid\Ulid as SymfonyUlid;
use Symfony\Component\Uid\Uuid as SymfonyUuid;
use Symfony\Component\Uid\UuidV4;
use Symfony\Component\Uid\UuidV7;
use Traversable;

use function array_map;
use function explode;
use function ftell;
use function fwrite;
use function hex2bin;
use function implode;
use function serialize;
use function sprintf;
use function str_repeat;
use function strlen;
use function strtoupper;
use function ucwords;
use function unserialize;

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
        $this->assertSame('id', $map->primaryKey);
        $this->assertTrue($map->incrementing);
        $this->assertSame(['title' => true, 'options' => true], $map->fillable);
        $this->assertSame(['price'], $map->hidden);
        $this->assertSame('created_at', $map->createdAt);
        $this->assertSame('updated_at', $map->updatedAt);
        $this->assertSame('deleted_at', $map->deletedAt);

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
            'tags' => AsCollection::class,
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
        $this->assertSame(Collection::class, $map->acceptedType('tags'));
        $this->assertSame(Mood::class, $map->acceptedType('mood'));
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
            'class that does not exist' => [__NAMESPACE__ . '\MissingColumns', 'The columns class [' . __NAMESPACE__ . '\MissingColumns] does not exist. Write it from the model\'s table with the make:columns command.'],
            'not a columns class' => [NotColumns::class, 'must extend [' . Columns::class . ']'],
            'protected property' => [ProtectedColumns::class, 'The column [name] on [' . ProtectedColumns::class . '] must be a public, non-static property.'],
            'static property' => [StaticColumns::class, 'The column [name] on [' . StaticColumns::class . '] must be a public, non-static property'],
            'null default' => [NullDefaultColumns::class, 'The column [note] on [' . NullDefaultColumns::class . '] cannot default to null: a nullable column is null until it is set.'],
            'default on a cast column' => [CastDefaultColumns::class, 'The column [mood] on [' . CastDefaultColumns::class . '] is stored through a cast, #[Encrypted] or #[Hashed], so its default cannot be worked out without a model. Set it in a creating hook.'],
            'default on the key' => [KeyDefaultColumns::class, 'The column [code] on [' . KeyDefaultColumns::class . '] cannot have a default value'],
            'default with a database default' => [DatabaseDefaultedColumns::class, 'The column [votes] on [' . DatabaseDefaultedColumns::class . '] cannot have a default value'],
            'decimal default without its scale' => [DecimalDefaultColumns::class, 'The default of the #[Decimal] column [price] on [' . DecimalDefaultColumns::class . '] must be a number written with 2 decimal places.'],
            'default that cannot be encoded' => [UnencodableDefaultColumns::class, 'The default of the column [ratios] on [' . UnencodableDefaultColumns::class . '] cannot be encoded as JSON.'],
            'nullable generated id' => [NullableUuidColumns::class, 'The #[Uuid] column [token] on [' . NullableUuidColumns::class . '] must be a string that is not nullable'],
            'two id markers' => [TwoIdMarkerColumns::class, 'The column [token] on [' . TwoIdMarkerColumns::class . '] can have only one of #[Uuid] and #[Ulid].'],
            'unknown uuid version' => [UuidVersionColumns::class, 'The #[Uuid] column [token] on [' . UuidVersionColumns::class . '] can be version 7 or version 4, and [6] was given.'],
            'generated id with a database default' => [DatabaseDefaultedUuidColumns::class, 'The #[Uuid] column [token] on [' . DatabaseDefaultedUuidColumns::class . '] is filled by the model'],
            'generated id stored as another binary format' => [MismatchedBinaryIdColumns::class, 'The #[Uuid] column [id] on [' . MismatchedBinaryIdColumns::class . '] must be a string that is not nullable, stored as it is or marked #[BinaryUuid].'],
            'binary marker on a type that is not a string' => [BinaryIntColumns::class, 'The #[BinaryUuid] column [id] on [' . BinaryIntColumns::class . '] must be typed as string.'],
            'binary id default that is not an id' => [BinaryDefaultColumns::class, 'The default of the column [tenant_id] on [' . BinaryDefaultColumns::class . '] must be a UUID written as text.'],
            'cast naming the binary cast' => [BinaryCastColumns::class, 'The [' . AsBinary::class . '] cast on the column [id] of [' . BinaryCastColumns::class . '] is declared by #[Binary], #[BinaryUuid] or #[BinaryUlid], not by #[Cast].'],
            'hidden marker on a column that is always hidden' => [HiddenHashedColumns::class, 'The #[Hashed] column [password] on [' . HiddenHashedColumns::class . '] is always left out of the model\'s array and JSON forms, so it cannot also be #[Hidden].'],
            'hidden marker on an encrypted column' => [HiddenEncryptedColumns::class, 'The #[Encrypted] column [token] on [' . HiddenEncryptedColumns::class . '] is always left out of the model\'s array and JSON forms, so it cannot also be #[Hidden].'],
            'fluent column' => [FluentColumns::class, 'The column [meta] on [' . FluentColumns::class . '] cannot be a [' . Fluent::class . '], which does not say what the column holds. Type the column as array or [' . ArrayObject::class . '].'],
            'fluent cast' => [FluentCastColumns::class, 'The column [meta] on [' . FluentCastColumns::class . '] cannot be a [' . Fluent::class . ']'],
            'cast argument that contains a comma' => [CommaCastColumns::class, 'An argument of the #[Cast] on the column [tags] of [' . CommaCastColumns::class . '] contains a comma, which separates one argument from the next: [a,b]. Pass each value as its own argument.'],
            'fillable numbered key' => [FillableKeyColumns::class, 'The #[PrimaryKey] column [id] on [' . FillableKeyColumns::class . '] is numbered by the database, so it cannot be #[Fillable].'],
            'fillable timestamp' => [FillableTimestampColumns::class, 'The #[CreatedAt] column [created_at] on [' . FillableTimestampColumns::class . '] is written by the model, so it cannot be #[Fillable].'],
            'no type' => [UntypedColumns::class, 'The column [name] on [' . UntypedColumns::class . '] must declare one type'],
            'union type' => [UnionColumns::class, 'must declare one type, or [int|string] for an identifier that holds either.'],
            'intersection in an identifier union' => [IntersectionUnionColumns::class, 'must declare one type, or [int|string] for an identifier that holds either.'],
            'two markers' => [TwoMarkerColumns::class, 'can have only one of #[Cast], #[Decimal], #[DateOnly], #[Encrypted], #[Hashed], #[Binary], #[BinaryUuid] and #[BinaryUlid].'],
            'encrypted with a cast that is not a collection' => [EncryptedCastColumns::class, 'An #[Encrypted] column can have a #[Cast] of [' . AsCollection::class . '].'],
            'encrypted type that has no stored text' => [EncryptedIntColumns::class, 'The #[Encrypted] column [pin] on [' . EncryptedIntColumns::class . '] must be typed as string, array, [' . ArrayObject::class . '], or [' . Collection::class . '] or a subclass of it that can be built.'],
            'encrypted column the database fills' => [EncryptedDefaultColumns::class, 'The #[Encrypted] column [token] on [' . EncryptedDefaultColumns::class . '] cannot be #[DatabaseDefault] or #[DatabaseGenerated]'],
            'encrypted collection cast naming a collection that cannot be built' => [EncryptedAbstractCollectionColumns::class, 'The [' . AsEncryptedCollection::class . '] cast on the column [labels] of [' . EncryptedAbstractCollectionColumns::class . '] cannot be built: The provided class must extend'],
            'hashed type that is not a string' => [HashedIntColumns::class, 'The #[Hashed] column [pin] on [' . HashedIntColumns::class . '] must be typed as string.'],
            'cast naming a built-in cast' => [BuiltInCastColumns::class, 'The #[Cast] on the column [payload] of [' . BuiltInCastColumns::class . '] names [Encrypted:Array], which is not a cast class. Mark the column #[Encrypted] beside its real type.'],
            'cast naming a date format' => [DateFormatCastColumns::class, 'names [datetime:Y-m-d], which is not a cast class. Type the column as [' . CarbonImmutable::class . ']. A format belongs where the value is output.'],
            'cast naming its arguments in one string' => [ArgumentStringCastColumns::class, 'names [' . AsCollection::class . ':' . LabelCollection::class . '], which is not a cast class. A cast\'s arguments go after its class name'],
            'cast naming an encrypted cast class' => [EncryptedClassCastColumns::class, 'The [' . AsEncryptedCollection::class . '] cast on the column [labels] of [' . EncryptedClassCastColumns::class . '] is declared by #[Encrypted] beside the property\'s type, not by #[Cast].'],
            'cast that only converts writes' => [InboundCastColumns::class, 'The [' . InboundCast::class . '] cast on the column [secret] of [' . InboundCastColumns::class . '] only converts writes'],
            'attribute whose class does not exist' => [UnknownAttributeColumns::class, 'The attribute #[' . __NAMESPACE__ . '\Hiden] on the column [name] of [' . UnknownAttributeColumns::class . '] names a class that does not exist. Check its use line and its spelling.'],
            'cast names a type' => [TypedCastColumns::class, 'The [int] cast on the column [votes] of [' . TypedCastColumns::class . '] is declared by the property\'s type'],
            'cast names a type in another case' => [UppercaseCastColumns::class, 'The [DateTime] cast on the column [seen_at]'],
            'cast names an enum' => [EnumCastColumns::class, 'The [' . Status::class . '] cast on the column [status] of [' . EnumCastColumns::class . '] is declared by the property\'s type'],
            'cast names a decimal' => [DecimalCastColumns::class, 'The [decimal:2] cast on the column [price]'],
            'cast the type implies' => [ImpliedCastColumns::class, 'The [' . AsStringable::class . '] cast on the column [title] of [' . ImpliedCastColumns::class . '] is declared by the property\'s type'],
            'collection cast naming the property type' => [ImpliedCollectionCastColumns::class, 'The [' . AsCollection::class . '] cast on the column [labels] of [' . ImpliedCollectionCastColumns::class . '] is declared by the property\'s type'],
            'collection cast building another class' => [OtherCollectionCastColumns::class, 'The [' . AsCollection::class . '] cast on the column [labels] of [' . OtherCollectionCastColumns::class . '] builds a [' . Collection::class . '], and the property is typed [' . LabelCollection::class . '].'],
            'collection that cannot be built' => [AbstractCollectionColumns::class, 'needs a #[Cast] for its [' . AbstractLabelCollection::class . '] type'],
            'collection cast naming a class that is no collection' => [NoCollectionCastColumns::class, 'The [' . AsCollection::class . '] cast on the column [labels] of [' . NoCollectionCastColumns::class . '] cannot be built: The provided class must extend [' . Collection::class . '] and be instantiable.'],
            'collection cast naming a collection that cannot be built' => [AbstractCollectionCastColumns::class, 'The [' . AsCollection::class . '] cast on the column [labels] of [' . AbstractCollectionCastColumns::class . '] cannot be built'],
            'implied cast given an argument' => [ImpliedCastArgumentColumns::class, 'The [' . AsArrayObject::class . '] cast on the column [settings] of [' . ImpliedCastArgumentColumns::class . '] is declared by the property\'s type'],
            'cast returning another class' => [OtherClassCastColumns::class, 'The [' . AsStringable::class . '] cast on the column [website] of [' . OtherClassCastColumns::class . '] returns [?' . Stringable::class . '], and the property is typed [' . Uri::class . '].'],
            'cast returning an object for a scalar' => [ObjectCastColumns::class, 'returns [?' . Stringable::class . '], and the property is typed [string].'],
            'cast class that is no caster' => [NoCasterColumns::class, 'The [stdClass] cast on the column [name] of [' . NoCasterColumns::class . '] must implement [' . CastsAttributes::class . '].'],
            'cast column with a type that says nothing' => [MixedCastColumns::class, 'The column [name] on [' . MixedCastColumns::class . '] has a cast, so it must be typed as a class or as string, int, float, bool or array: [mixed] does not say what it holds.'],
            'decimal that is not a string' => [FloatDecimalColumns::class, 'The #[Decimal] column [price] on [' . FloatDecimalColumns::class . '] must be a string'],
            'date-only that is not a date' => [StringDateColumns::class, 'The #[DateOnly] column [born_on] on [' . StringDateColumns::class . '] must be typed as [' . CarbonImmutable::class . ']'],
            'mutable date' => [MutableDateColumns::class, 'needs a #[Cast] for its [' . Carbon::class . '] type. Dates are typed as [' . CarbonImmutable::class . ']'],
            'enum without values' => [UnitEnumColumns::class, 'The enum column [suit] on [' . UnitEnumColumns::class . '] must be a backed enum'],
            'two database markers' => [TwoDatabaseMarkerColumns::class, 'can have only one of #[DatabaseDefault] and #[DatabaseGenerated].'],
            'readonly property' => [ReadonlyColumns::class, 'The column [name] on [' . ReadonlyColumns::class . '] cannot be readonly, have hooks or restrict who sets it'],
            'property with a hook' => [HookedColumns::class, 'The column [name] on [' . HookedColumns::class . '] cannot be readonly, have hooks or restrict who sets it'],
            'asymmetric visibility' => [PrivateSetColumns::class, 'The column [name] on [' . PrivateSetColumns::class . '] cannot be readonly, have hooks or restrict who sets it'],
            'two keys' => [TwoKeyColumns::class, '[' . TwoKeyColumns::class . '] can mark only one column with #[PrimaryKey], and both [id] and [code] are marked.'],
            'nullable key' => [NullableKeyColumns::class, 'The #[PrimaryKey] column [id] on [' . NullableKeyColumns::class . '] must be an int or a string that is not nullable. A string key can be #[Binary], #[BinaryUuid] or #[BinaryUlid], and no key can have #[Decimal], #[Encrypted], #[Hashed] or #[Cast].'],
            'identifier key' => [IdentifierKeyColumns::class, 'The #[PrimaryKey] column [id] on [' . IdentifierKeyColumns::class . '] must be an int or a string'],
            'decimal key' => [DecimalKeyColumns::class, 'The #[PrimaryKey] column [id] on [' . DecimalKeyColumns::class . '] must be an int or a string'],
            'key with a database default' => [DefaultedKeyColumns::class, 'The #[PrimaryKey] column [id] on [' . DefaultedKeyColumns::class . '] cannot be #[DatabaseDefault] or #[DatabaseGenerated].'],
            'incrementing string key' => [IncrementingTextKeyColumns::class, 'The #[PrimaryKey] column [id] on [' . IncrementingTextKeyColumns::class . '] is a string, and only an int key can be incrementing.'],
            'fillable generated column' => [FillableGeneratedColumns::class, 'The column [slug] on [' . FillableGeneratedColumns::class . '] is #[DatabaseGenerated], so it cannot be #[Fillable].'],
            'two creation times' => [TwoCreatedAtColumns::class, '[' . TwoCreatedAtColumns::class . '] can mark only one column with #[CreatedAt], and both [created_at] and [made_at] are marked.'],
            'two timestamp markers on a column' => [TwoTimestampMarkerColumns::class, 'The column [changed_at] on [' . TwoTimestampMarkerColumns::class . '] can have only one of #[CreatedAt], #[UpdatedAt] and #[DeletedAt].'],
            'date-only timestamp' => [DateOnlyTimestampColumns::class, 'The #[UpdatedAt] column [updated_on] on [' . DateOnlyTimestampColumns::class . '] must be typed as [' . CarbonImmutable::class . '], without #[Cast] or #[DateOnly].'],
            'string timestamp' => [StringTimestampColumns::class, 'The #[CreatedAt] column [created_at] on [' . StringTimestampColumns::class . '] must be typed as [' . CarbonImmutable::class . ']'],
            'generated timestamp' => [GeneratedTimestampColumns::class, 'The #[UpdatedAt] column [updated_at] on [' . GeneratedTimestampColumns::class . '] is written by the model, so it cannot be #[DatabaseGenerated].'],
            'deletion time that is not nullable' => [RequiredDeletedAtColumns::class, 'The #[DeletedAt] column [deleted_at] on [' . RequiredDeletedAtColumns::class . '] must be nullable'],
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
            'key property' => [KeyPropertyModel::class, 'The $primaryKey property is not supported on [' . KeyPropertyModel::class . '], which declares its columns. Mark the key column with #[PrimaryKey] on [' . PlainColumns::class . '] instead.'],
            'incrementing property' => [IncrementingPropertyModel::class, 'The $incrementing property is not supported on [' . IncrementingPropertyModel::class . '], which declares its columns. An int key is incrementing unless it is marked #[PrimaryKey(incrementing: false)].'],
            'fillable property' => [FillablePropertyModel::class, 'The $fillable property is not supported on [' . FillablePropertyModel::class . '], which declares its columns. Mark each column with #[Fillable] on [' . PlainColumns::class . '] instead.'],
            'guarded property' => [GuardedPropertyModel::class, 'The $guarded property is not supported on [' . GuardedPropertyModel::class . ']'],
            'hidden property' => [HiddenPropertyModel::class, 'The $hidden property is not supported on [' . HiddenPropertyModel::class . '], which declares its columns. Mark each column with #[Hidden] on [' . PlainColumns::class . '] instead.'],
            'timestamps property' => [TimestampsPropertyModel::class, 'The $timestamps property is not supported on [' . TimestampsPropertyModel::class . '], which declares its columns. Mark the columns with #[CreatedAt] and #[UpdatedAt] on [' . PlainColumns::class . '] instead.'],
            'creation time constant' => [CreatedAtConstantModel::class, 'The CREATED_AT constant is not supported on [' . CreatedAtConstantModel::class . '], which declares its columns. Mark the column with #[CreatedAt] on [' . PlainColumns::class . '] instead.'],
            'update time constant' => [UpdatedAtConstantModel::class, 'The UPDATED_AT constant is not supported on [' . UpdatedAtConstantModel::class . ']'],
            'deletion time constant' => [DeletedAtConstantModel::class, 'The DELETED_AT constant is not supported on [' . DeletedAtConstantModel::class . '], which declares its columns. Mark the column with #[DeletedAt] on [' . PlainColumns::class . '] instead.'],
            'soft deletes without a marked column' => [SoftDeletingModel::class, 'uses soft deletes, so [' . PlainColumns::class . '] must mark a column with #[DeletedAt].'],
            'marked deletion time without soft deletes' => [HardDeletingModel::class, '[' . ArticleColumns::class . '] marks [deleted_at] with #[DeletedAt], so the model [' . HardDeletingModel::class . '] must use the [' . SoftDeletes::class . '] trait.'],
            'fillable method that is no accessor' => [FillableHelperModel::class, 'The #[Fillable] method [' . FillableHelperModel::class . '::nickname()] must be a public or protected instance method without required parameters that returns [' . Attribute::class . '].'],
            'fillable accessor that may be null' => [FillableNullableAccessorModel::class, 'The #[Fillable] method [' . FillableNullableAccessorModel::class . '::nickname()] must be a public or protected instance method without required parameters that returns [' . Attribute::class . '].'],
            'attributes property' => [AttributesPropertyModel::class, 'The $attributes property is not supported on [' . AttributesPropertyModel::class . '], which declares its columns. Give each column its default value on [' . PlainColumns::class . '] instead'],
            'unique id flag' => [UniqueIdFlagModel::class, 'The $usesUniqueIds property is not supported on [' . UniqueIdFlagModel::class . '], which declares its columns. Mark each column with #[Uuid] or #[Ulid] on [' . PlainColumns::class . '] instead.'],
            'defaults method' => [DefaultsMethodModel::class, 'The defaults() method is not supported on [' . DefaultsMethodModel::class . ']'],
            'factory trait' => [FactoryTraitModel::class, 'Using the HasFactory trait, or overriding factory() or newFactory(), is not supported on [' . FactoryTraitModel::class . '], which declares its columns. Name its factory with #[UseFactory] instead.'],
            'factory method that nothing calls' => [NewFactoryMethodModel::class, 'Using the HasFactory trait, or overriding factory() or newFactory(), is not supported on [' . NewFactoryMethodModel::class . ']'],
            'unique id trait' => [UniqueIdTraitModel::class, 'using a unique id trait is not supported on [' . UniqueIdTraitModel::class . '], which declares its columns. Mark each column with #[Uuid] or #[Ulid] on [' . TextKeyColumns::class . '] instead'],
            'fillable accessor of a column' => [FillableColumnAccessorModel::class, 'The #[Fillable] method [' . FillableColumnAccessorModel::class . '::name()] names the column [name]. Mark the column on [' . PlainColumns::class . '] instead.'],
            'fillable accessor without declared columns' => [UndeclaredFillableModel::class, 'The #[Fillable] method [' . UndeclaredFillableModel::class . '::nickname()] is only read on a model that declares its columns. Add #[UseColumns] to the model.'],
            'appends property' => [AppendsPropertyModel::class, 'The $appends property is not supported on [' . AppendsPropertyModel::class . '], which declares its columns. Put #[Appended] on each accessor method instead.'],
            'appended method that is no accessor' => [AppendedHelperModel::class, 'The #[Appended] method [' . AppendedHelperModel::class . '::nickname()] must be a public or protected instance method without required parameters that returns [' . Attribute::class . '].'],
            'appended accessor of a column' => [AppendedColumnAccessorModel::class, 'The #[Appended] method [' . AppendedColumnAccessorModel::class . '::name()] names the column [name]. A column is in the array form already, so give the accessor a name of its own.'],
            'appended accessor without declared columns' => [UndeclaredAppendedModel::class, 'The #[Appended] method [' . UndeclaredAppendedModel::class . '::nickname()] is only read on a model that declares its columns. Add #[UseColumns] to the model.'],
            'touches property' => [TouchesPropertyModel::class, 'The $touches property is not supported on [' . TouchesPropertyModel::class . '], which declares its columns. Put #[Touches] on each relation method instead.'],
            'touches method that returns no relation' => [TouchesHelperModel::class, 'The #[Touches] method [' . TouchesHelperModel::class . '::owner()] must be a public instance method without required parameters whose return type is a relation class.'],
            'touches method without declared columns' => [UndeclaredTouchesModel::class, 'The #[Touches] method [' . UndeclaredTouchesModel::class . '::owner()] is only read on a model that declares its columns. Add #[UseColumns] to the model.'],
            'accessor of a column with a default' => [DefaultedAccessorModel::class, 'The column [is_active] on [' . DefaultedColumns::class . '] cannot have a default value: [' . DefaultedAccessorModel::class . '::isActive()] is its accessor, and a default is stored as written, without the accessor\'s setter. Set it in a creating hook.'],
            'method attribute whose class does not exist' => [UnknownMethodAttributeModel::class, 'The attribute #[' . __NAMESPACE__ . '\Appnded] on [' . UnknownMethodAttributeModel::class . '::nickname()] names a class that does not exist. Check its use line and its spelling.'],
            'columns class without a column of the parent model\'s' => [IncompleteColumnsModel::class, 'The columns class [' . TextKeyColumns::class . '] of the model [' . IncompleteColumnsModel::class . '] must declare the column [name], which [' . PlainColumns::class . '] declares: #[UseColumns] names that class on [' . PlainModel::class . '].'],
            'columns class without a column of a trait\'s' => [IncompleteTraitColumnsModel::class, 'The columns class [' . TextKeyColumns::class . '] of the model [' . IncompleteTraitColumnsModel::class . '] must declare the column [name], which [' . PlainColumns::class . '] declares: #[UseColumns] names that class on [' . NamesPlainColumns::class . '].'],
            'property named like a column' => [ColumnNamedPropertyModel::class, 'The column [name] on [' . PlainColumns::class . '] has the name of a property of the model [' . ColumnNamedPropertyModel::class . '], which PHP reads in place of the column. Rename one of them.'],
            'private parent property named like a column' => [ColumnNamedParentPropertyModel::class, 'The column [name] on [' . PlainColumns::class . '] has the name of a property of the model [' . ColumnNamedParentPropertyModel::class . ']'],
            'column named like a public property of the base model' => [ExistsColumnModel::class, 'The column [exists] on [' . ExistsColumns::class . '] has the name of a property of the model [' . ExistsColumnModel::class . ']'],
            'column named like a base model property made public' => [PublicTableColumnModel::class, 'The column [table] on [' . TableColumns::class . '] has the name of a property of the model [' . PublicTableColumnModel::class . ']'],
        ];
    }

    public function testAColumnMayHaveTheNameOfAPropertyThatIsNotReadInItsPlace(): void
    {
        $model = (new TableColumnModel)->forceFill(['table' => 'flights']);

        $this->assertSame('flights', $model->table);
        $this->assertSame('schema_tables', $model->getTable());

        // PHP never reads a static property through an instance.
        $this->assertSame('Taylor', (new StaticNameColumnModel)->forceFill(['name' => 'Taylor'])->name);
    }

    public function testWritesStoreTheFormTheTypeNames(): void
    {
        $article = new ArticleModel;

        $article->subject_id = 5;
        $article->title = 'First';
        $article->is_draft = true;
        $article->score = 4;
        $article->price = '199.5';
        $article->status = Status::Draft;
        $article->options = ['featured' => true];
        $article->subject_id = null;

        $this->assertSame([
            'subject_id' => null,
            'title' => 'First',
            'is_draft' => true,
            'score' => 4.0,
            'price' => '199.50',
            'status' => 'draft',
            'options' => '{"featured":true}',
        ], $article->getAttributes());

        $this->assertSame(Status::Draft, $article->status);
        $this->assertSame(['featured' => true], $article->options);
    }

    #[DataProvider('rejectedWrites')]
    public function testWritesOfAnotherTypeAreRejected(string $column, mixed $value, string $accepts, string $given): void
    {
        $article = new ArticleModel;

        try {
            $article->{$column} = $value;
            $this->fail("Writing [{$column}] should have been rejected.");
        } catch (InvalidArgumentException $exception) {
            $this->assertSame(
                sprintf('The column [%s] on [%s] accepts [%s], but [%s] was given.', $column, ArticleModel::class, $accepts, $given),
                $exception->getMessage(),
            );
        }

        $this->assertArrayNotHasKey($column, $article->getAttributes());
    }

    /**
     * @return array<string, array{string, mixed, string, string}>
     */
    public static function rejectedWrites(): array
    {
        return [
            'numeric string to int' => ['views', '180', 'int', 'string'],
            'bool to int' => ['views', true, 'int', 'bool'],
            'float to int' => ['views', 1.5, 'int', 'float'],
            'int to string' => ['title', 100, 'string', 'int'],
            'int to bool' => ['is_draft', 1, 'bool', 'int'],
            'numeric string to float' => ['score', '4.5', 'float', 'string'],
            'JSON text to array' => ['options', '["featured"]', 'array', 'string'],
            'object to array' => ['options', new stdClass, 'array', 'stdClass'],
            'text to date' => ['published_at', '2026-01-05 09:00:00', 'DateTimeInterface', 'string'],
            'empty text to date' => ['published_at', '', 'DateTimeInterface', 'string'],
            'text to day' => ['reviewed_on', '2026-01-05', 'DateTimeInterface', 'string'],
            'float to decimal' => ['price', 199.5, 'string', 'float'],
            'int to decimal' => ['price', 199, 'string', 'int'],
            'backing value to enum' => ['status', 'draft', Status::class, 'string'],
            'another enum to enum' => ['status', Mood::Calm, Status::class, Mood::class],
            'array to collection' => ['tags', ['new'], Collection::class, 'array'],
            'backing value to an enum with its own cast' => ['mood', 'calm', Mood::class, 'string'],
        ];
    }

    public function testNullIsRejectedForColumnsThatAreNotNullable(): void
    {
        $article = new ArticleModel;

        foreach (['title', 'status', 'price'] as $column) {
            try {
                $article->{$column} = null;
                $this->fail("Writing null to [{$column}] should have been rejected.");
            } catch (InvalidArgumentException $exception) {
                $this->assertSame("The column [{$column}] on [" . ArticleModel::class . '] is not nullable.', $exception->getMessage());
            }
        }
    }

    #[TestWith(['free'])]
    #[TestWith(['199.505'])]
    public function testDecimalsMustBeNumbersThatFitTheScale(string $price): void
    {
        $article = new ArticleModel;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The column [price] on [' . ArticleModel::class . "] takes a number with at most 2 decimal places, and [{$price}] was given.");

        $article->price = $price;
    }

    public function testDateOnlyColumnsKeepTheCallersDay(): void
    {
        $article = new ArticleModel;

        $article->reviewed_on = CarbonImmutable::parse('2026-01-05 00:30:00', 'Asia/Tokyo');

        $this->assertSame('2026-01-05', $article->getAttributes()['reviewed_on']);
        $this->assertSame('2026-01-05 00:00:00', $article->reviewed_on->format('Y-m-d H:i:s'));
    }

    public function testNamesThatAreNotColumnsCannotBeWritten(): void
    {
        $article = new ArticleModel;

        try {
            $article->titel = 'First';
            $this->fail('An undeclared name was written.');
        } catch (LogicException $exception) {
            $this->assertSame('The attribute [titel] is not a column of [' . ArticleModel::class . '].', $exception->getMessage());
        }

        try {
            $article->forceFill(['options->code' => 'HV']);
            $this->fail('A JSON path was written on a model.');
        } catch (LogicException $exception) {
            $this->assertSame('The JSON path [options->code] cannot be written on [' . ArticleModel::class . ']. Assign the whole value of [options], or update the path with a query.', $exception->getMessage());
        }

        $this->expectException(LogicException::class);

        (new ArticleModel)->forceFill(['titel' => 'First']);
    }

    public function testGeneratedColumnsCannotBeWritten(): void
    {
        $article = new ArticleModel;

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The column [slug] on [' . ArticleModel::class . '] is generated by the database and cannot be written.');

        $article->slug = 'first';
    }

    public function testUnsetColumnsThatAreNotNullableCannotBeRead(): void
    {
        $article = new ArticleModel;

        $this->assertNull($article->options);
        $this->assertFalse(isset($article->title));
        $this->assertNull($article->title ?? null);

        $this->expectException(MissingAttributeException::class);

        $article->title;
    }

    public function testAccessorsAndMutatorsDecideTheirOwnValues(): void
    {
        $profile = new ProfileModel;

        $profile->full_name = 'taylor otwell';

        $this->assertSame('taylor otwell', $profile->getAttributes()['name']);
        $this->assertSame('Taylor Otwell', $profile->name);
        $this->assertSame('TO', $profile->initials);
    }

    public function testAnAccessorDecidesWhetherAnUnsetColumnIsSet(): void
    {
        $profile = new ProfileModel;

        $this->assertSame('Untitled', $profile->title);
        $this->assertTrue(isset($profile->title));
        $this->assertFalse(isset($profile->summary));
    }

    public function testTheKeyComesFromTheMarkedColumn(): void
    {
        $this->assertTrue(PlainModel::declaresColumns());
        $this->assertSame('id', (new PlainModel)->getKeyName());
        $this->assertSame('int', (new PlainModel)->getKeyType());
        $this->assertTrue((new PlainModel)->getIncrementing());

        $this->assertSame('string', (new TextKeyModel)->getKeyType());
        $this->assertFalse((new TextKeyModel)->getIncrementing());

        $this->assertSame('code', (new AssignedKeyModel)->getKeyName());
        $this->assertSame('int', (new AssignedKeyModel)->getKeyType());
        $this->assertFalse((new AssignedKeyModel)->getIncrementing());

        $this->assertFalse(UndeclaredModel::declaresColumns());
    }

    public function testAModelThatMarksNoKeyHasNone(): void
    {
        $model = new KeylessModel;

        $this->assertFalse($model->hasPrimaryKey());
        $this->assertNull($model->getKey());
        $this->assertFalse($model->getIncrementing());

        // A pivot is found by its foreign keys, and Pivot's own $incrementing and $guarded are not the model's.
        $this->assertFalse((new KeylessPivot)->hasPrimaryKey());

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The [' . KeylessModel::class . '] model has no primary key.');

        $model->getQualifiedKeyName();
    }

    public function testTimestampsComeFromTheMarkedColumns(): void
    {
        $plain = new PlainModel;

        $this->assertFalse($plain->usesTimestamps());
        $this->assertFalse($plain->hasUpdateTimestamp());
        $this->assertNull($plain->getCreatedAtColumn());
        $this->assertNull($plain->getUpdatedAtColumn());
        $this->assertTrue(PlainModel::isIgnoringTouch());

        $renamed = new RenamedTimestampModel;

        $this->assertTrue($renamed->usesTimestamps());
        $this->assertNull($renamed->getCreatedAtColumn());
        $this->assertSame('changed_at', $renamed->getUpdatedAtColumn());
        $this->assertFalse(RenamedTimestampModel::isIgnoringTouch());
        $this->assertSame('removed_at', $renamed->getDeletedAtColumn());

        $article = new ArticleModel;

        $this->assertSame('created_at', $article->getCreatedAtColumn());
        $this->assertSame('updated_at', $article->getUpdatedAtColumn());
        $this->assertSame('deleted_at', $article->getDeletedAtColumn());
    }

    public function testAColumnNamedLikeATimestampIsNotADateUnlessItIsMarked(): void
    {
        $model = new RenamedTimestampModel;
        $model->setRawAttributes(['id' => 1, 'created_at' => 'spring'], true);

        $model->created_at = 'summer';

        $this->assertTrue($model->isDirty('created_at'));
    }

    public function testAnUnserializedModelKnowsWhatItsColumnsDeclare(): void
    {
        $serialized = serialize(new ArticleModel);

        // As in a worker that has not used the class yet.
        Model::flushState();

        $model = unserialize($serialized);

        $this->assertTrue($model->isFillable('title'));
        $this->assertSame('deleted_at', $model->getDeletedAtColumn());

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('setKeyName() is not supported on [' . ArticleModel::class . '], which declares its columns.');

        $model->setKeyName('title');
    }

    public function testADeclaredPivotHasTimestampsWhenItMarksThem(): void
    {
        // Any other pivot has them only when it is given their values.
        $pivot = StampedPivot::fromAttributes(new PlainModel, ['article_id' => 1], 'article_tag');

        $this->assertTrue($pivot->usesTimestamps());
        $this->assertSame('created_at', $pivot->getCreatedAtColumn());
        $this->assertSame('updated_at', $pivot->getUpdatedAtColumn());
    }

    public function testTheMapHoldsDefaultsGeneratedIdsAndRequiredColumns(): void
    {
        $map = ColumnMap::fromClass(DefaultedColumns::class);

        // Each default is held as the column stores it.
        $this->assertSame([
            'votes' => 0,
            'rating' => 1.0,
            'is_active' => true,
            'locale' => 'en',
            'tags' => '["new"]',
            'price' => '0.00',
            'status' => 'draft',
        ], $map->defaults);
        $this->assertSame(['id' => ColumnMap::UUID_V7, 'public_id' => ColumnMap::ULID, 'token' => ColumnMap::UUID_V4], $map->generatedIds);
        $this->assertSame(ColumnMap::UUID_V7, $map->keyIdKind());
        $this->assertSame(['name' => true], $map->required);
        $this->assertSame(['created_at' => true], $map->requiredTimestamps);
    }

    public function testACastColumnTakesItsCastFromItsTypeOrItsMarker(): void
    {
        $map = ColumnMap::fromClass(CastColumns::class);

        $this->assertSame([
            'tags' => AsCollection::class,
            'labels' => AsCollection::class . ':' . LabelCollection::class,
            'settings' => AsArrayObject::class,
            'title' => AsStringable::class,
            'body' => AsHtmlString::class,
            'website' => AsUri::class,
            'grouped' => AsCollection::class . ':' . LabelCollection::class,
            'secret' => 'hashed',
        ], $map->casts);
        $this->assertSame([
            'tags' => Collection::class,
            'labels' => LabelCollection::class,
            'settings' => ArrayObject::class,
            'title' => Stringable::class,
            'body' => HtmlString::class,
            'website' => Uri::class,
            'grouped' => Collection::class,
            'secret' => 'string',
        ], $map->types);
        $this->assertSame(['secret'], $map->hidden);
    }

    public function testACastColumnTakesAValueOfItsDeclaredType(): void
    {
        $model = new CastModel;
        $model->labels = new LabelCollection(['new']);
        $model->website = new Uri('https://hypervel.org');
        $model->settings = null;

        $this->assertSame(['labels' => '["new"]', 'website' => 'https://hypervel.org', 'settings' => null], $model->getAttributes());
        $this->assertInstanceOf(LabelCollection::class, (new CastModel)->setRawAttributes(['labels' => '["new"]'])->labels);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The column [secret] on [' . CastModel::class . '] accepts [string], but [int] was given.');

        $model->secret = 5;
    }

    public function testAnEncryptedColumnTakesItsCastFromItsType(): void
    {
        $map = ColumnMap::fromClass(SecretColumns::class);

        $this->assertSame([
            'token' => 'encrypted',
            'payload' => 'encrypted:array',
            'labels' => AsEncryptedCollection::class,
            'sorted' => AsEncryptedCollection::class . ':' . LabelCollection::class,
            'names' => AsEncryptedCollection::class . ':,' . Stringable::class,
            'settings' => AsEncryptedArrayObject::class,
        ], $map->casts);
        $this->assertSame([
            'token' => 'string',
            'payload' => 'array',
            'labels' => Collection::class,
            'sorted' => LabelCollection::class,
            'names' => Collection::class,
            'settings' => ArrayObject::class,
        ], $map->types);
        $this->assertSame(['token', 'payload', 'labels', 'sorted', 'names', 'settings'], $map->hidden);
    }

    public function testEncryptedColumnsAreStoredWithTheModelsEncrypter(): void
    {
        Model::encryptUsing($encrypter = new Encrypter(str_repeat('a', 16)));

        $model = new SecretModel;
        $model->token = 'abc';
        $model->payload = ['plan' => 'pro'];
        $model->labels = new Collection(['new']);
        $model->sorted = new LabelCollection(['a']);
        $model->names = new Collection([new Stringable('Taylor')]);
        $model->settings = new ArrayObject(['theme' => 'dark']);
        $model->labels->push('sale');

        $stored = array_map($encrypter->decryptString(...), $model->getAttributes());

        $this->assertSame([
            'token' => 'abc',
            'payload' => '{"plan":"pro"}',
            'labels' => '["new","sale"]',
            'sorted' => '["a"]',
            'names' => '["Taylor"]',
            'settings' => '{"theme":"dark"}',
        ], $stored);

        $read = (new SecretModel)->setRawAttributes($model->getAttributes());

        $this->assertSame('abc', $read->token);
        $this->assertSame(['plan' => 'pro'], $read->payload);
        $this->assertSame(['new', 'sale'], $read->labels->all());
        $this->assertInstanceOf(LabelCollection::class, $read->sorted);
        $this->assertInstanceOf(Stringable::class, $read->names->first());
        $this->assertSame('dark', $read->settings['theme']);

        $read->payload = null;

        $this->assertNull($read->getAttributes()['payload']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The column [labels] on [' . SecretModel::class . '] accepts [' . Collection::class . '], but [array] was given.');

        $read->labels = ['new'];
    }

    public function testANewModelStartsWithItsDefaults(): void
    {
        // A class's later instances are copies of a recorded first state, which carries the defaults too.
        new DefaultedModel;
        new DefaultedModel;

        $model = new DefaultedModel;

        $this->assertSame(0, $model->votes);
        $this->assertSame(1.0, $model->rating);
        $this->assertSame(['new'], $model->tags);
        $this->assertSame(Status::Draft, $model->status);
        $this->assertSame('en', $model->locale);
        $this->assertFalse($model->isDirty());
    }

    public function testEachMarkedColumnReceivesTheIdItsMarkerNames(): void
    {
        $model = new DefaultedModel;
        $model->token = '5d2b7a6e-8a1f-4c1b-9d0a-3f6f6f1b2c3d';

        $this->assertTrue($model->usesUniqueIds());
        $this->assertSame(['id', 'public_id', 'token'], $model->uniqueIds());

        $model->setUniqueIds();

        $this->assertInstanceOf(UuidV7::class, SymfonyUuid::fromString($model->id));
        $this->assertTrue(Str::isUlid($model->public_id));
        $this->assertSame('5d2b7a6e-8a1f-4c1b-9d0a-3f6f6f1b2c3d', $model->token);
        $this->assertInstanceOf(UuidV4::class, SymfonyUuid::fromString($model->newUniqueIdFor('token')));

        // A lookup by key is checked against the key column's marker, whatever the other columns hold.
        $this->assertTrue($model->isValidUniqueId($model->id));
        $this->assertFalse($model->isValidUniqueId($model->public_id));
        $this->assertTrue((new PlainModel)->isValidUniqueId('anything'));
    }

    public function testABinaryColumnCanBeTheKeyAndReceiveAnId(): void
    {
        $map = ColumnMap::fromClass(BinaryKeyColumns::class);

        $this->assertSame('id', $map->primaryKey);
        $this->assertFalse($map->incrementing);
        $this->assertSame(ColumnMap::UUID_V7, $map->keyIdKind());
        $this->assertSame([
            'id' => ColumnMap::BINARY_UUID,
            'tenant_id' => ColumnMap::BINARY_UUID,
            'public_id' => ColumnMap::BINARY_ULID,
            'digest' => ColumnMap::BINARY,
        ], $map->binary);
        $this->assertSame(['digest'], $map->hidden);
        $this->assertSame(['tenant_id' => hex2bin('018f4e1c5b7a7c3d9e2f0a1b2c3d4e5f')], $map->defaults);

        $model = new BinaryKeyModel;
        $model->setUniqueIds();

        $this->assertTrue(Str::isUuid($model->id));
        $this->assertSame(16, strlen($model->getAttributes()['id']));
    }

    public function testBinaryColumnsAreReadAsTextAndStoredAsBytes(): void
    {
        $model = new BinaryKeyModel;
        $model->id = '550E8400-E29B-41D4-A716-446655440000';
        $model->public_id = '01arz3ndektsv4rrffq69g5fav';
        $model->digest = "\x00\xff";

        $this->assertSame(hex2bin('550e8400e29b41d4a716446655440000'), $model->getAttributes()['id']);
        $this->assertSame(SymfonyUlid::fromString('01ARZ3NDEKTSV4RRFFQ69G5FAV')->toBinary(), $model->getAttributes()['public_id']);
        $this->assertSame("\x00\xff", $model->getAttributes()['digest']);

        $this->assertSame('550e8400-e29b-41d4-a716-446655440000', $model->id);
        $this->assertSame('01ARZ3NDEKTSV4RRFFQ69G5FAV', $model->public_id);
        $this->assertSame("\x00\xff", $model->digest);

        // Bytes have no JSON form, so that column is left out.
        $this->assertSame([
            'tenant_id' => '018f4e1c-5b7a-7c3d-9e2f-0a1b2c3d4e5f',
            'id' => '550e8400-e29b-41d4-a716-446655440000',
            'public_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
        ], $model->toArray());
    }

    public function testBinaryColumnsReadAStreamWithoutConsumingIt(): void
    {
        $id = fopen('php://memory', 'r+');
        fwrite($id, hex2bin('550e8400e29b41d4a716446655440000'));
        $digest = fopen('php://memory', 'r+');
        fwrite($digest, "\x00\xff");

        try {
            $model = (new BinaryKeyModel)->setRawAttributes(['id' => $id, 'digest' => $digest], true);

            $this->assertSame('550e8400-e29b-41d4-a716-446655440000', $model->id);
            $this->assertSame('550e8400-e29b-41d4-a716-446655440000', $model->id);
            $this->assertSame(0, ftell($id));
            $this->assertSame("\x00\xff", $model->digest);
            $this->assertSame("\x00\xff", $model->getOriginal('digest'));

            // The same bytes written as a string are the value the stream holds.
            $model->id = '550e8400-e29b-41d4-a716-446655440000';
            $model->digest = "\x00\xff";

            $this->assertFalse($model->isDirty());

            $model->digest = "\x01";

            $this->assertTrue($model->isDirty('digest'));

            // A value that holds no bytes beside a stream is a change, not an error.
            $model->setRawAttributes(['digest' => 5] + $model->getAttributes());

            $this->assertTrue($model->isDirty('digest'));
        } finally {
            fclose($id);
            fclose($digest);
        }
    }

    #[TestWith(['id', '', 'UUID'], 'a blank string')]
    #[TestWith(['id', 'abcdefghijklmnop', 'UUID'], 'sixteen bytes')]
    #[TestWith(['id', '01ARZ3NDEKTSV4RRFFQ69G5FAV', 'UUID'], 'a ULID for a UUID')]
    #[TestWith(['public_id', '550e8400-e29b-41d4-a716-446655440000', 'ULID'], 'a UUID for a ULID')]
    public function testABinaryIdColumnTakesOnlyItsIdAsText(string $column, string $value, string $id): void
    {
        $model = new BinaryKeyModel;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("The column [{$column}] on [" . BinaryKeyModel::class . "] takes a {$id} written as text, which the given string is not.");

        $model->{$column} = $value;
    }

    public function testBinaryColumnsAreBoundAsBinary(): void
    {
        $bytes = hex2bin('550e8400e29b41d4a716446655440000');
        $model = new BinaryKeyModel;
        $model->id = '550e8400-e29b-41d4-a716-446655440000';
        $model->digest = "\x00\xff";

        $this->assertEquals([
            'tenant_id' => new BinaryParameter(hex2bin('018f4e1c5b7a7c3d9e2f0a1b2c3d4e5f')),
            'id' => new BinaryParameter($bytes),
            'digest' => new BinaryParameter("\x00\xff"),
        ], $model->getDatabaseAttributesForInsert());

        // A lookup key is found by its bytes, whatever letter case the caller holds.
        $this->assertEquals(new BinaryParameter($bytes), Model::binaryKeyBinding('550E8400-E29B-41D4-A716-446655440000', ColumnMap::BINARY_UUID));
        $this->assertSame($parameter = new BinaryParameter($bytes), Model::binaryKeyBinding($parameter, ColumnMap::BINARY_UUID));
        $this->assertNull(Model::binaryKeyBinding('not-a-uuid', ColumnMap::BINARY_UUID));
        $this->assertNull(Model::binaryKeyBinding(5, ColumnMap::BINARY_UUID));

        $this->assertEquals(new BinaryParameter($bytes), $model->encodeBinaryAttributeForDatabase('id', '550e8400-e29b-41d4-a716-446655440000'));
        $this->assertEquals(new BinaryParameter("\x01"), $model->encodeBinaryAttributeForDatabase('digest', "\x01"));

        // A key of raw bytes is any string, bound as it is.
        $keyed = new DigestKeyModel;
        $keyed->digest = "\x00\xff";

        $this->assertEquals(new BinaryParameter("\x00\xff"), Model::binaryKeyBinding("\x00\xff", ColumnMap::BINARY));
        $this->assertEquals(['digest' => new BinaryParameter("\x00\xff")], $keyed->getDatabaseAttributesForInsert());

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The column [id] on [' . BinaryKeyModel::class . '] takes a UUID written as text, which the given string is not.');

        $model->encodeBinaryAttributeForDatabase('id', 'not-a-uuid');
    }

    public function testOnlyMarkedNamesAreFillable(): void
    {
        $model = new ArticleModel;

        $this->assertSame(['title', 'options', 'headline', 'summary'], $model->getFillable());
        $this->assertTrue($model->isFillable('title'));
        $this->assertTrue($model->isFillable('headline'));
        $this->assertFalse($model->isFillable('price'));
        $this->assertSame(['*'], $model->getGuarded());

        $model->fill(['title' => 'First', 'headline' => 'second']);

        $this->assertSame('SECOND', $model->title);

        try {
            $model->fill(['title' => 'Third', 'price' => '1.00', 'views' => 3]);
            $this->fail('The attributes that are not fillable were not rejected.');
        } catch (MassAssignmentException $exception) {
            $this->assertSame('The attributes [price, views] are not marked #[Fillable] on [' . ArticleModel::class . '], so they cannot be mass assigned.', $exception->getMessage());
        }

        // A pivot's open guard does not make an unmarked column fillable.
        $this->assertFalse((new KeylessPivot)->isFillable('name'));
        $this->assertSame(['*'], (new KeylessPivot)->getGuarded());
    }

    public function testAFillableAccessorWithoutASetterCannotBeAssigned(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The #[Fillable] accessor for [summary] on [' . ArticleModel::class . '] has no setter, so nothing can be assigned to it.');

        (new ArticleModel)->fill(['summary' => 'Short']);
    }

    public function testMarkedAccessorsAreAppended(): void
    {
        $model = (new ContactModel)->forceFill(['name' => 'taylor otwell']);

        $this->assertSame(['initials'], $model->getAppends());
        $this->assertTrue($model->hasAppended('initials'));
        $this->assertFalse($model->hasAppended('name'));
        $this->assertSame(['name' => 'taylor otwell', 'initials' => 'TO'], $model->toArray());
    }

    public function testAnAppendedAccessorWithoutAGetterCannotBeSerialized(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The #[Appended] method [' . AppendedSetterModel::class . '::nickname()] returns an Attribute without a getter, so there is nothing to add to the array form.');

        (new AppendedSetterModel)->toArray();
    }

    public function testMarkedRelationsAreTouched(): void
    {
        $model = new ContactModel;

        $this->assertSame(['owner'], $model->getTouchedRelations());
        $this->assertTrue($model->touches('owner'));
        $this->assertFalse($model->touches('initials'));
    }

    public function testMarkedColumnsAreHidden(): void
    {
        $model = (new ArticleModel)->forceFill(['title' => 'First', 'price' => '1.00']);

        $this->assertSame(['price'], $model->getHidden());
        $this->assertSame(['title' => 'First'], $model->attributesToArray());
    }

    /**
     * @param Closure(PlainModel): mixed $change
     */
    #[DataProvider('perInstanceSetters')]
    public function testSettersOfOneInstanceAreRejected(Closure $change, string $message): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($message . '() is not supported on [' . PlainModel::class . '], which declares its columns.');

        $change(new PlainModel);
    }

    /**
     * @return array<string, array{Closure(PlainModel): mixed, string}>
     */
    public static function perInstanceSetters(): array
    {
        return [
            'key name' => [fn (PlainModel $model) => $model->setKeyName('name'), 'setKeyName'],
            'key type' => [fn (PlainModel $model) => $model->setKeyType('string'), 'setKeyType'],
            'incrementing' => [fn (PlainModel $model) => $model->setIncrementing(false), 'setIncrementing'],
            'fillable' => [fn (PlainModel $model) => $model->fillable(['name']), 'fillable'],
            'merged fillable' => [fn (PlainModel $model) => $model->mergeFillable(['name']), 'mergeFillable'],
            'guarded' => [fn (PlainModel $model) => $model->guard([]), 'guard'],
            'merged guarded' => [fn (PlainModel $model) => $model->mergeGuarded(['name']), 'mergeGuarded'],
            'appended' => [fn (PlainModel $model) => $model->append('name'), 'append'],
            'appends' => [fn (PlainModel $model) => $model->setAppends(['name']), 'setAppends'],
            'merged appends' => [fn (PlainModel $model) => $model->mergeAppends(['name']), 'mergeAppends'],
            'no appends' => [fn (PlainModel $model) => $model->withoutAppends(), 'withoutAppends'],
            'touched relations' => [fn (PlainModel $model) => $model->setTouchedRelations(['owner']), 'setTouchedRelations'],
        ];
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
    #[PrimaryKey]
    public int $id;

    #[Fillable]
    public string $title;

    public bool $is_draft;

    #[Fillable]
    public ?array $options;

    #[Decimal(2)]
    #[Hidden]
    public string $price;

    public Status $status;

    public Priority $priority;

    public Mood $mood;

    public Collection $tags;

    public int|string|null $subject_id;

    public FrameworkCarbonImmutable $published_at;

    #[DateOnly]
    public ?CarbonImmutable $reviewed_on;

    #[DatabaseGenerated]
    public string $slug;

    #[DatabaseDefault]
    public int $views;

    #[CreatedAt]
    public ?CarbonImmutable $created_at;

    #[UpdatedAt]
    public ?CarbonImmutable $updated_at;

    #[DeletedAt]
    public ?CarbonImmutable $deleted_at;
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
    #[PrimaryKey]
    #[Uuid]
    public string $id;

    #[Ulid]
    public string $public_id;

    #[Uuid(version: 4)]
    public string $token;

    public string $name;

    public int $votes = 0;

    public float $rating = 1;

    public bool $is_active = true;

    public ?string $locale = 'en';

    /** @var list<string> */
    public array $tags = ['new'];

    #[Decimal(2)]
    public string $price = '0.00';

    public Status $status = Status::Draft;

    #[CreatedAt]
    public CarbonImmutable $created_at;
}

class LabelCollection extends Collection
{
}

abstract class AbstractLabelCollection extends Collection
{
}

class InboundCast implements CastsInboundAttributes
{
    public function set(Model $model, string $key, mixed $value, array $attributes): string
    {
        return strtoupper($value);
    }
}

class CastColumns extends Columns
{
    public Collection $tags;

    public LabelCollection $labels;

    public ?ArrayObject $settings;

    public Stringable $title;

    public HtmlString $body;

    public Uri $website;

    #[Cast(AsCollection::class, LabelCollection::class)]
    public Collection $grouped;

    #[Hashed]
    public string $secret;
}

#[UseColumns(CastColumns::class)]
class CastModel extends Model
{
}

class InboundCastColumns extends Columns
{
    #[Cast(InboundCast::class)]
    public string $secret;
}

class SecretColumns extends Columns
{
    #[Encrypted]
    public string $token;

    #[Encrypted]
    public ?array $payload;

    #[Encrypted]
    public Collection $labels;

    #[Encrypted]
    public LabelCollection $sorted;

    #[Encrypted]
    #[Cast(AsCollection::class, '', Stringable::class)]
    public Collection $names;

    #[Encrypted]
    public ArrayObject $settings;
}

#[UseColumns(SecretColumns::class)]
class SecretModel extends Model
{
}

class EncryptedCastColumns extends Columns
{
    #[Encrypted]
    #[Cast(AsStringable::class)]
    public Stringable $title;
}

class EncryptedIntColumns extends Columns
{
    #[Encrypted]
    public int $pin;
}

class EncryptedDefaultColumns extends Columns
{
    #[Encrypted]
    #[DatabaseDefault]
    public string $token;
}

class EncryptedAbstractCollectionColumns extends Columns
{
    #[Encrypted]
    #[Cast(AsCollection::class, AbstractLabelCollection::class)]
    public Collection $labels;
}

class HashedIntColumns extends Columns
{
    #[Hashed]
    public int $pin;
}

class BuiltInCastColumns extends Columns
{
    #[Cast('Encrypted:Array')]
    public array $payload;
}

class DateFormatCastColumns extends Columns
{
    #[Cast('datetime:Y-m-d')]
    public CarbonImmutable $seen_at;
}

class ArgumentStringCastColumns extends Columns
{
    #[Cast(AsCollection::class . ':' . LabelCollection::class)]
    public LabelCollection $labels;
}

class EncryptedClassCastColumns extends Columns
{
    #[Cast(AsEncryptedCollection::class)]
    public Collection $labels;
}

class UnknownAttributeColumns extends Columns
{
    #[Hiden] // @phpstan-ignore attribute.notFound (The test asserts that an attribute whose class does not exist is rejected.)
    public string $name;
}

class ImpliedCastColumns extends Columns
{
    #[Cast(AsStringable::class)]
    public Stringable $title;
}

class ImpliedCollectionCastColumns extends Columns
{
    #[Cast(AsCollection::class, LabelCollection::class)]
    public LabelCollection $labels;
}

class OtherCollectionCastColumns extends Columns
{
    #[Cast(AsCollection::class)]
    public LabelCollection $labels;
}

class AbstractCollectionColumns extends Columns
{
    public AbstractLabelCollection $labels;
}

class NoCollectionCastColumns extends Columns
{
    #[Cast(AsCollection::class, stdClass::class)]
    public stdClass $labels;
}

class AbstractCollectionCastColumns extends Columns
{
    #[Cast(AsCollection::class, AbstractLabelCollection::class)]
    public Collection $labels;
}

class ImpliedCastArgumentColumns extends Columns
{
    #[Cast(AsArrayObject::class, 'nullable')]
    public ArrayObject $settings;
}

class OtherClassCastColumns extends Columns
{
    #[Cast(AsStringable::class)]
    public Uri $website;
}

class ObjectCastColumns extends Columns
{
    #[Cast(AsStringable::class)]
    public string $name;
}

class NoCasterColumns extends Columns
{
    #[Cast(stdClass::class)]
    public string $name;
}

class MixedCastColumns extends Columns
{
    #[Cast(AsStringable::class)]
    public mixed $name;
}

class NullDefaultColumns extends Columns
{
    public ?string $note = null;
}

class CastDefaultColumns extends Columns
{
    public Mood $mood = Mood::Calm;
}

class KeyDefaultColumns extends Columns
{
    #[PrimaryKey(incrementing: false)]
    public int $code = 1;
}

class DatabaseDefaultedColumns extends Columns
{
    #[DatabaseDefault]
    public int $votes = 0;
}

class DecimalDefaultColumns extends Columns
{
    #[Decimal(2)]
    public string $price = '0';
}

class UnencodableDefaultColumns extends Columns
{
    /** @var list<float> */
    public array $ratios = [NAN];
}

class NullableUuidColumns extends Columns
{
    #[Uuid]
    public ?string $token;
}

class TwoIdMarkerColumns extends Columns
{
    #[Uuid]
    #[Ulid]
    public string $token;
}

class UuidVersionColumns extends Columns
{
    #[Uuid(version: 6)]
    public string $token;
}

class DatabaseDefaultedUuidColumns extends Columns
{
    #[Uuid]
    #[DatabaseDefault]
    public string $token;
}

class MismatchedBinaryIdColumns extends Columns
{
    #[Uuid]
    #[BinaryUlid]
    public string $id;
}

class BinaryIntColumns extends Columns
{
    #[BinaryUuid]
    public int $id;
}

class BinaryDefaultColumns extends Columns
{
    #[BinaryUuid]
    public string $tenant_id = 'main';
}

class BinaryCastColumns extends Columns
{
    #[Cast(AsBinary::class, 'uuid')]
    public string $id;
}

class HiddenHashedColumns extends Columns
{
    #[Hashed]
    #[Hidden]
    public string $password;
}

class HiddenEncryptedColumns extends Columns
{
    #[Encrypted]
    #[Hidden]
    public string $token;
}

class FluentColumns extends Columns
{
    public Fluent $meta;
}

class FluentCastColumns extends Columns
{
    #[Cast(AsFluent::class)]
    public array $meta;
}

class CommaCastColumns extends Columns
{
    #[Cast(AsCollection::class, 'a,b')]
    public Collection $tags;
}

class BinaryKeyColumns extends Columns
{
    #[PrimaryKey]
    #[Uuid]
    #[BinaryUuid]
    public string $id;

    #[BinaryUuid]
    public string $tenant_id = '018f4e1c-5b7a-7c3d-9e2f-0a1b2c3d4e5f';

    #[BinaryUlid]
    public ?string $public_id;

    #[Binary]
    public ?string $digest;
}

#[UseColumns(BinaryKeyColumns::class)]
class BinaryKeyModel extends Model
{
}

class DigestKeyColumns extends Columns
{
    #[PrimaryKey]
    #[Binary]
    public string $digest;
}

#[UseColumns(DigestKeyColumns::class)]
class DigestKeyModel extends Model
{
}

class FillableKeyColumns extends Columns
{
    #[PrimaryKey]
    #[Fillable]
    public int $id;
}

class FillableTimestampColumns extends Columns
{
    #[CreatedAt]
    #[Fillable]
    public ?CarbonImmutable $created_at;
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
    #[Encrypted]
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

class ReadonlyColumns extends Columns
{
    public readonly string $name;
}

class HookedColumns extends Columns
{
    public string $name {
        get => 'Taylor';
    }
}

class PrivateSetColumns extends Columns
{
    public private(set) string $name;
}

class TwoKeyColumns extends Columns
{
    #[PrimaryKey]
    public int $id;

    #[PrimaryKey]
    public string $code;
}

class NullableKeyColumns extends Columns
{
    #[PrimaryKey]
    public ?int $id;
}

class IdentifierKeyColumns extends Columns
{
    #[PrimaryKey]
    public int|string $id;
}

class DecimalKeyColumns extends Columns
{
    #[PrimaryKey]
    #[Decimal(0)]
    public string $id;
}

class DefaultedKeyColumns extends Columns
{
    #[PrimaryKey]
    #[DatabaseDefault]
    public string $id;
}

class IncrementingTextKeyColumns extends Columns
{
    #[PrimaryKey(incrementing: true)]
    public string $id;
}

class FillableGeneratedColumns extends Columns
{
    #[Fillable]
    #[DatabaseGenerated]
    public string $slug;
}

class TwoCreatedAtColumns extends Columns
{
    #[CreatedAt]
    public CarbonImmutable $created_at;

    #[CreatedAt]
    public CarbonImmutable $made_at;
}

class TwoTimestampMarkerColumns extends Columns
{
    #[CreatedAt]
    #[UpdatedAt]
    public CarbonImmutable $changed_at;
}

class DateOnlyTimestampColumns extends Columns
{
    #[UpdatedAt]
    #[DateOnly]
    public CarbonImmutable $updated_on;
}

class StringTimestampColumns extends Columns
{
    #[CreatedAt]
    public string $created_at;
}

class GeneratedTimestampColumns extends Columns
{
    #[UpdatedAt]
    #[DatabaseGenerated]
    public CarbonImmutable $updated_at;
}

class RequiredDeletedAtColumns extends Columns
{
    #[DeletedAt]
    public CarbonImmutable $deleted_at;
}

class PlainColumns extends Columns
{
    #[PrimaryKey]
    public int $id;

    public string $name;
}

class KeylessColumns extends Columns
{
    public string $name;
}

class ProfileColumns extends Columns
{
    public string $name;

    public ?string $title;

    #[DatabaseGenerated]
    public ?array $summary;
}

class TextKeyColumns extends Columns
{
    #[PrimaryKey]
    public string $id;
}

class AssignedKeyColumns extends Columns
{
    #[PrimaryKey(incrementing: false)]
    public int $code;
}

class RenamedTimestampColumns extends Columns
{
    #[PrimaryKey]
    public int $id;

    #[UpdatedAt]
    #[DatabaseDefault]
    public CarbonImmutable $changed_at;

    #[DeletedAt]
    public ?CarbonImmutable $removed_at;

    public ?string $created_at;
}

class StampedPivotColumns extends Columns
{
    public int $article_id;

    #[CreatedAt]
    public ?CarbonImmutable $created_at;

    #[UpdatedAt]
    public ?CarbonImmutable $updated_at;
}

#[UseColumns(ArticleColumns::class)]
class ArticleModel extends Model
{
    use SoftDeletes;

    /**
     * @return Attribute<never, string>
     */
    #[Fillable]
    protected function headline(): Attribute
    {
        return Attribute::make(set: fn (string $value): array => ['title' => strtoupper($value)]);
    }

    /**
     * @return Attribute<string, never>
     */
    #[Fillable]
    protected function summary(): Attribute
    {
        return Attribute::make(get: fn (): string => 'summary');
    }
}

#[UseColumns(ProfileColumns::class)]
class ProfileModel extends Model
{
    /** @return Attribute<string, never> */
    protected function name(): Attribute
    {
        return Attribute::make(get: fn (string $value): string => ucwords($value));
    }

    /** @return Attribute<never, string> */
    protected function fullName(): Attribute
    {
        return Attribute::make(set: fn (string $value): array => ['name' => $value]);
    }

    /** @return Attribute<string, never> */
    protected function initials(): Attribute
    {
        return Attribute::make(get: fn (): string => implode('', array_map(
            static fn (string $word): string => strtoupper($word[0]),
            explode(' ', $this->attributes['name']),
        )));
    }

    /** @return Attribute<string, never> */
    protected function title(): Attribute
    {
        return Attribute::make(get: fn (?string $value): string => $value ?? 'Untitled');
    }
}

#[UseColumns(PlainColumns::class)]
class PlainModel extends Model
{
}

#[UseColumns(TextKeyColumns::class)]
class TextKeyModel extends Model
{
}

#[UseColumns(AssignedKeyColumns::class)]
class AssignedKeyModel extends Model
{
}

#[UseColumns(RenamedTimestampColumns::class)]
class RenamedTimestampModel extends Model
{
    use SoftDeletes;
}

#[UseColumns(StampedPivotColumns::class)]
class StampedPivot extends Pivot
{
}

#[UseColumns(KeylessColumns::class)]
class KeylessPivot extends Pivot
{
}

#[UseColumns(KeylessColumns::class)]
class KeylessModel extends Model
{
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

class KeyPropertyModel extends PlainModel
{
    protected ?string $primaryKey = 'id';
}

class IncrementingPropertyModel extends PlainModel
{
    public bool $incrementing = false;
}

class FillablePropertyModel extends PlainModel
{
    protected array $fillable = ['name'];
}

class GuardedPropertyModel extends PlainModel
{
    protected array $guarded = [];
}

class HiddenPropertyModel extends PlainModel
{
    protected array $hidden = ['name'];
}

class TimestampsPropertyModel extends PlainModel
{
    public bool $timestamps = false;
}

class CreatedAtConstantModel extends PlainModel
{
    public const ?string CREATED_AT = 'made_at';
}

class UpdatedAtConstantModel extends PlainModel
{
    public const ?string UPDATED_AT = null;
}

class DeletedAtConstantModel extends PlainModel
{
    public const string DELETED_AT = 'removed_at';
}

class SoftDeletingModel extends PlainModel
{
    use SoftDeletes;
}

#[UseColumns(ArticleColumns::class)]
class HardDeletingModel extends Model
{
}

#[UseColumns(DefaultedColumns::class)]
class DefaultedModel extends Model
{
}

class AttributesPropertyModel extends PlainModel
{
    protected array $attributes = ['name' => 'Taylor'];
}

class UniqueIdFlagModel extends PlainModel
{
    public bool $usesUniqueIds = true;
}

class DefaultsMethodModel extends PlainModel
{
    protected function defaults(): array
    {
        return ['name' => 'Taylor'];
    }
}

#[UseColumns(TextKeyColumns::class)]
class UniqueIdTraitModel extends Model
{
    use HasUuids;
}

class FactoryTraitModel extends PlainModel
{
    use HasFactory;
}

class NewFactoryMethodModel extends PlainModel
{
    protected static function newFactory(): ?Factory
    {
        return null;
    }
}

class FillableHelperModel extends PlainModel
{
    #[Fillable]
    public function nickname(): string
    {
        return 'nickname';
    }
}

class FillableNullableAccessorModel extends PlainModel
{
    /**
     * @return null|Attribute<never, string>
     */
    #[Fillable]
    protected function nickname(): ?Attribute
    {
        return null;
    }
}

class FillableColumnAccessorModel extends PlainModel
{
    /**
     * @return Attribute<string, string>
     */
    #[Fillable]
    protected function name(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => $value);
    }
}

#[UseColumns(PlainColumns::class)]
class ContactModel extends Model
{
    /**
     * @return Attribute<string, never>
     */
    #[Appended]
    protected function initials(): Attribute
    {
        return Attribute::make(get: fn (): string => implode('', array_map(
            static fn (string $word): string => strtoupper($word[0]),
            explode(' ', $this->name),
        )));
    }

    /**
     * @return BelongsTo<PlainModel, $this>
     */
    #[Touches]
    public function owner(): BelongsTo
    {
        return $this->belongsTo(PlainModel::class, 'id');
    }
}

class AppendedSetterModel extends PlainModel
{
    /**
     * @return Attribute<never, string>
     */
    #[Appended]
    protected function nickname(): Attribute
    {
        return Attribute::make(set: fn (string $value): array => ['name' => $value]);
    }
}

class AppendsPropertyModel extends PlainModel
{
    protected array $appends = ['nickname'];
}

class AppendedHelperModel extends PlainModel
{
    #[Appended]
    public function nickname(): string
    {
        return 'nickname';
    }
}

class AppendedColumnAccessorModel extends PlainModel
{
    /**
     * @return Attribute<string, never>
     */
    #[Appended]
    protected function name(): Attribute
    {
        return Attribute::make(get: fn (string $value): string => $value);
    }
}

class TouchesPropertyModel extends PlainModel
{
    protected array $touches = ['owner'];
}

class TouchesHelperModel extends PlainModel
{
    #[Touches]
    public function owner(): PlainModel
    {
        return new PlainModel;
    }
}

class UndeclaredFillableModel extends Model
{
    /**
     * @return Attribute<never, string>
     */
    #[Fillable]
    protected function nickname(): Attribute
    {
        return Attribute::make(set: fn (string $value): array => ['name' => $value]);
    }
}

class UndeclaredAppendedModel extends Model
{
    /**
     * @return Attribute<string, never>
     */
    #[Appended]
    protected function nickname(): Attribute
    {
        return Attribute::make(get: fn (): string => 'nickname');
    }
}

class UndeclaredTouchesModel extends Model
{
    /**
     * @return BelongsTo<PlainModel, $this>
     */
    #[Touches]
    public function owner(): BelongsTo
    {
        return $this->belongsTo(PlainModel::class, 'owner_id');
    }
}

class DefaultedAccessorModel extends DefaultedModel
{
    /**
     * @return Attribute<never, bool>
     */
    protected function isActive(): Attribute
    {
        return Attribute::make(set: fn (bool $value): bool => $value);
    }
}

class UnknownMethodAttributeModel extends PlainModel
{
    /**
     * @return Attribute<string, never>
     */
    #[Appnded] // @phpstan-ignore attribute.notFound (The test asserts that an attribute whose class does not exist is rejected.)
    protected function nickname(): Attribute
    {
        return Attribute::make(get: fn (): string => 'nickname');
    }
}

#[UseColumns(TextKeyColumns::class)]
class IncompleteColumnsModel extends PlainModel
{
}

#[UseColumns(PlainColumns::class)]
trait NamesPlainColumns
{
}

#[UseColumns(TextKeyColumns::class)]
class IncompleteTraitColumnsModel extends Model
{
    use NamesPlainColumns;

    protected ?string $table = 'plain';
}

class ColumnNamedPropertyModel extends PlainModel
{
    protected string $name = 'property';
}

abstract class PrivateNamePropertyModel extends Model
{
    private string $name = 'property';

    /**
     * Get the property the column of the same name would be mistaken for.
     */
    public function propertyName(): string
    {
        return $this->name;
    }
}

#[UseColumns(PlainColumns::class)]
class ColumnNamedParentPropertyModel extends PrivateNamePropertyModel
{
    protected ?string $table = 'plain';
}

class ExistsColumns extends Columns
{
    #[PrimaryKey]
    public int $id;

    public bool $exists;
}

#[UseColumns(ExistsColumns::class)]
class ExistsColumnModel extends Model
{
    protected ?string $table = 'plain';
}

class TableColumns extends Columns
{
    #[PrimaryKey]
    public int $id;

    public string $table;
}

#[UseColumns(TableColumns::class)]
class TableColumnModel extends Model
{
    protected ?string $table = 'schema_tables';
}

#[UseColumns(TableColumns::class)]
class PublicTableColumnModel extends Model
{
    public ?string $table = 'schema_tables';
}

class StaticNameColumnModel extends PlainModel
{
    public static string $name = 'static';
}
