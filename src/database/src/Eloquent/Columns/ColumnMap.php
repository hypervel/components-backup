<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Columns;

use BackedEnum;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException as BrickMathException;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable as BaseCarbonImmutable;
use DateTimeInterface;
use Hypervel\Contracts\Database\Eloquent\Castable;
use Hypervel\Contracts\Database\Eloquent\CastsAttributes;
use Hypervel\Contracts\Database\Eloquent\CastsInboundAttributes;
use Hypervel\Contracts\Support\Arrayable;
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
use Hypervel\Database\Eloquent\Casts\Json;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Support\BinaryCodec;
use Hypervel\Support\CarbonImmutable;
use Hypervel\Support\Collection;
use Hypervel\Support\Fluent;
use Hypervel\Support\HtmlString;
use Hypervel\Support\Stringable;
use Hypervel\Support\Uri;
use InvalidArgumentException;
use LogicException;
use ReflectionClass;
use ReflectionEnum;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;
use ReflectionUnionType;

use function array_filter;
use function class_exists;
use function count;
use function enum_exists;
use function explode;
use function get_parent_class;
use function implode;
use function in_array;
use function interface_exists;
use function is_a;
use function is_string;
use function is_subclass_of;
use function preg_match;
use function sort;
use function sprintf;
use function str_contains;
use function str_starts_with;
use function strtolower;
use function trim;

/**
 * The columns a model class declares, read once from its columns class.
 *
 * Every column has a kind. A built-in kind names the conversion between the stored value and the
 * declared type, so a read or a write looks the kind up instead of working it out. The cast kind
 * leaves the conversion to the column's cast.
 *
 * @internal
 */
class ColumnMap
{
    public const int INT = 1;

    public const int FLOAT = 2;

    public const int BOOL = 3;

    public const int STRING = 4;

    public const int JSON = 5;

    public const int DATETIME = 6;

    public const int DATE = 7;

    public const int DECIMAL = 8;

    public const int STRING_ENUM = 9;

    public const int INT_ENUM = 10;

    /**
     * An identifier that holds integers or strings, such as the id of a polymorphic relation.
     */
    public const int ID = 11;

    /**
     * A column converted by its cast.
     */
    public const int CAST = 12;

    /**
     * Bytes stored as they are.
     */
    public const int BINARY = 13;

    /**
     * A UUID or a ULID that is read and written as text and stored as its 16 bytes.
     */
    public const int BINARY_UUID = 14;

    public const int BINARY_ULID = 15;

    /**
     * The identifiers the model fills in for a new row.
     */
    public const int UUID_V7 = 1;

    public const int UUID_V4 = 2;

    public const int ULID = 3;

    private const array SCALARS = ['int' => self::INT, 'float' => self::FLOAT, 'bool' => self::BOOL, 'string' => self::STRING];

    /**
     * The casts a property type declares, which a #[Cast] cannot name.
     */
    private const array TYPED_CASTS = [
        'int' => true, 'integer' => true, 'real' => true, 'float' => true, 'double' => true, 'string' => true,
        'bool' => true, 'boolean' => true, 'array' => true, 'json' => true, 'decimal' => true,
        'date' => true, 'datetime' => true, 'immutable_date' => true, 'immutable_datetime' => true,
    ];

    /**
     * The casts a property type declares by being one of these classes. A collection subclass declares its own.
     */
    private const array IMPLIED_CASTS = [
        Collection::class => AsCollection::class,
        ArrayObject::class => AsArrayObject::class,
        Stringable::class => AsStringable::class,
        HtmlString::class => AsHtmlString::class,
        Uri::class => AsUri::class,
    ];

    /**
     * Create a new column map instance.
     *
     * @param array<string, int> $kinds the kind of every declared column
     * @param array<string, bool> $nullable whether each column accepts null
     * @param array<string, non-negative-int> $scales the scale of each decimal column
     * @param array<string, class-string<BackedEnum>> $enums the class of each enum column
     * @param array<string, string> $casts the cast of every column that converts its stored value
     * @param array<string, string> $types the declared type of every column converted by its cast
     * @param list<string> $databaseDefaults the columns the database fills when an insert leaves them out
     * @param list<string> $databaseGenerated the columns the database sets on every write
     * @param null|string $primaryKey the key column, or null when the class marks none
     * @param bool $incrementing whether the database numbers the key
     * @param array<string, true> $fillable the columns that may be mass assigned, as keys
     * @param list<string> $hidden the columns left out of the model's array and JSON forms
     * @param null|string $createdAt the column holding the creation time
     * @param null|string $updatedAt the column holding the time of the last update
     * @param null|string $deletedAt the column holding the time of a soft delete
     * @param array<string, int> $generatedIds the columns the model fills with a UUID or ULID, and which kind
     * @param array<string, mixed> $defaults the stored value a new model starts with for each column that has a default
     * @param array<string, true> $required the columns an insert must supply a value for, as keys
     * @param array<string, true> $requiredTimestamps the timestamp columns an insert must supply while the model's timestamps are off, as keys
     * @param array<string, int> $binary the binding kind of each column stored as bytes
     */
    public function __construct(
        public readonly array $kinds,
        public readonly array $nullable,
        public readonly array $scales,
        public readonly array $enums,
        public readonly array $casts,
        public readonly array $types,
        public readonly array $databaseDefaults,
        public readonly array $databaseGenerated,
        public readonly ?string $primaryKey,
        public readonly bool $incrementing,
        public readonly array $fillable,
        public readonly array $hidden,
        public readonly ?string $createdAt,
        public readonly ?string $updatedAt,
        public readonly ?string $deletedAt,
        public readonly array $generatedIds,
        public readonly array $defaults,
        public readonly array $required,
        public readonly array $requiredTimestamps,
        public readonly array $binary,
    ) {
    }

    /**
     * Read the columns a class declares as typed public properties.
     *
     * @param class-string $columns
     *
     * @throws LogicException
     */
    public static function fromClass(string $columns): self
    {
        if (! class_exists($columns)) {
            throw new LogicException(sprintf('The columns class [%s] does not exist. Write it from the model\'s table with the make:columns command.', $columns));
        }

        if (! is_subclass_of($columns, Columns::class)) {
            throw new LogicException(sprintf('The columns class [%s] must extend [%s].', $columns, Columns::class));
        }

        $kinds = $nullable = $scales = $enums = $casts = $types = $databaseDefaults = $databaseGenerated = $fillable = $hidden = $generatedIds = $defaults = $required = $requiredTimestamps = $binaryColumns = [];
        $primaryKey = null;
        $incrementing = false;
        $timestamps = ['CreatedAt' => null, 'UpdatedAt' => null, 'DeletedAt' => null];

        foreach ((new ReflectionClass($columns))->getProperties() as $property) {
            $name = $property->getName();

            if (! $property->isPublic() || $property->isStatic()) {
                throw new LogicException(sprintf('The column [%s] on [%s] must be a public, non-static property.', $name, $columns));
            }

            // A columns class is never instantiated, so PHP enforces none of these and each would claim
            // a protection that does not exist.
            if ($property->isReadOnly() || $property->hasHooks() || $property->isPrivateSet() || $property->isProtectedSet()) {
                throw new LogicException(sprintf(
                    'The column [%s] on [%s] cannot be readonly, have hooks or restrict who sets it: a columns class is only read for its declarations. Mark a column the application does not write with #[DatabaseGenerated], and compute a value in an Attribute accessor on the model.',
                    $name,
                    $columns,
                ));
            }

            // PHP ignores an attribute it cannot resolve, so a marker without its use line, or misspelled, would do nothing.
            foreach ($property->getAttributes() as $attribute) {
                if (! class_exists($attribute->getName())) {
                    throw new LogicException(sprintf(
                        'The attribute #[%s] on the column [%s] of [%s] names a class that does not exist. Check its use line and its spelling.',
                        $attribute->getName(),
                        $name,
                        $columns,
                    ));
                }
            }

            [$type, $nullable[$name]] = self::declaredType($property, $columns);

            $cast = ($property->getAttributes(Cast::class)[0] ?? null)?->newInstance();
            $decimal = $property->getAttributes(Decimal::class)[0] ?? null;
            $dateOnly = $property->getAttributes(DateOnly::class) !== [];
            $encrypted = $property->getAttributes(Encrypted::class) !== [];
            $hashed = $property->getAttributes(Hashed::class) !== [];
            $binary = $property->getAttributes(Binary::class) !== [];
            $binaryUuid = $property->getAttributes(BinaryUuid::class) !== [];
            $binaryUlid = $property->getAttributes(BinaryUlid::class) !== [];
            $isDate = $type === BaseCarbonImmutable::class || $type === CarbonImmutable::class;

            // A collection cast says how a collection is built, so it is the one cast encryption can sit beside.
            $encryptedCollection = $encrypted && $cast?->type === AsCollection::class;

            if (count(array_filter([$cast !== null && ! $encryptedCollection, $decimal !== null, $dateOnly, $encrypted, $hashed, $binary, $binaryUuid, $binaryUlid])) > 1) {
                throw new LogicException(sprintf(
                    'The column [%s] on [%s] can have only one of #[Cast], #[Decimal], #[DateOnly], #[Encrypted], #[Hashed], #[Binary], #[BinaryUuid] and #[BinaryUlid]. An #[Encrypted] column can have a #[Cast] of [%s].',
                    $name,
                    $columns,
                    AsCollection::class,
                ));
            }

            if ($cast !== null) {
                // The model joins a cast's arguments with commas and splits them again when it builds the cast.
                foreach ($cast->arguments as $argument) {
                    if (is_string($argument) && str_contains($argument, ',')) {
                        throw new LogicException(sprintf(
                            'An argument of the #[Cast] on the column [%s] of [%s] contains a comma, which separates one argument from the next: [%s]. Pass each value as its own argument.',
                            $name,
                            $columns,
                            $argument,
                        ));
                    }
                }

                if ($cast->type === AsFluent::class || is_a($type, Fluent::class, true)) {
                    throw self::fluentColumnError($name, $columns);
                }

                // Cast names are matched as the model matches them, whatever their case.
                $castName = trim(strtolower($cast->type));

                // The collection cast builds the class its first argument names, which the property type must be able to hold.
                // A class it cannot build is left for the cast to reject when it is built below.
                $collectionClass = $cast->type === AsCollection::class
                    ? (($cast->arguments[0] ?? '') === '' ? Collection::class : (string) $cast->arguments[0])
                    : null;

                if ($collectionClass !== null && ! (is_a($collectionClass, Collection::class, true) && (new ReflectionClass($collectionClass))->isInstantiable())) {
                    $collectionClass = null;
                }

                if ($collectionClass !== null && ! is_a($collectionClass, $type, true)) {
                    throw new LogicException(sprintf(
                        'The [%s] cast on the column [%s] of [%s] builds a [%s], and the property is typed [%s].',
                        $cast->type,
                        $name,
                        $columns,
                        $collectionClass,
                        $type,
                    ));
                }

                if (isset(self::TYPED_CASTS[$castName])
                    || str_starts_with($castName, 'decimal:')
                    || (enum_exists($cast->type) && ! is_subclass_of($cast->type, Castable::class))
                    || ($cast->type !== AsCollection::class && $cast->type === (self::IMPLIED_CASTS[$type] ?? null))
                    || ($collectionClass === $type && ($cast->arguments[1] ?? '') === '')) {
                    throw new LogicException(sprintf(
                        'The [%s] cast on the column [%s] of [%s] is declared by the property\'s type, not by #[Cast].',
                        $cast->type,
                        $name,
                        $columns,
                    ));
                }

                if (! class_exists($cast->type)) {
                    throw new LogicException(sprintf(
                        'The #[Cast] on the column [%s] of [%s] names [%s], which is not a cast class. %s',
                        $name,
                        $columns,
                        $cast->type,
                        match (true) {
                            $castName === 'encrypted', str_starts_with($castName, 'encrypted:') => 'Mark the column #[Encrypted] beside its real type.',
                            $castName === 'hashed' => 'Mark the column #[Hashed].',
                            $castName === 'collection' => sprintf('Type the column as [%s].', Collection::class),
                            $castName === 'object' => sprintf('Type the column as array or [%s].', ArrayObject::class),
                            $castName === 'timestamp' => sprintf('Type the column as [%s] and read getTimestamp().', BaseCarbonImmutable::class),
                            $castName === 'json:unicode' => 'A column that needs its own JSON encoding uses a cast class.',
                            preg_match('/^(immutable_)?(date|datetime):/', $castName) === 1 => sprintf('Type the column as [%s]. A format belongs where the value is output.', BaseCarbonImmutable::class),
                            default => "A cast's arguments go after its class name, as in #[Cast(Money::class, 'usd')].",
                        },
                    ));
                }

                if ($cast->type === AsEncryptedCollection::class || $cast->type === AsEncryptedArrayObject::class) {
                    throw new LogicException(sprintf(
                        'The [%s] cast on the column [%s] of [%s] is declared by #[Encrypted] beside the property\'s type, not by #[Cast].%s',
                        $cast->type,
                        $name,
                        $columns,
                        $cast->type === AsEncryptedCollection::class ? sprintf(' A collection that maps its items adds a #[Cast] of [%s] with the same arguments.', AsCollection::class) : '',
                    ));
                }

                if ($cast->type === AsBinary::class) {
                    throw new LogicException(sprintf(
                        'The [%s] cast on the column [%s] of [%s] is declared by #[Binary], #[BinaryUuid] or #[BinaryUlid], not by #[Cast].',
                        $cast->type,
                        $name,
                        $columns,
                    ));
                }

                $kinds[$name] = self::CAST;
                $casts[$name] = ($encryptedCollection ? AsEncryptedCollection::class : $cast->type)
                    . ($cast->arguments === [] ? '' : ':' . implode(',', $cast->arguments));
            } elseif ($decimal !== null) {
                $scale = $decimal->newInstance()->scale;

                if ($type !== 'string' || $scale < 0) {
                    throw new LogicException(sprintf('The #[Decimal] column [%s] on [%s] must be a string with a scale of zero or more.', $name, $columns));
                }

                $kinds[$name] = self::DECIMAL;
                $scales[$name] = $scale;
                $casts[$name] = 'decimal:' . $scale;
            } elseif ($dateOnly) {
                if (! $isDate) {
                    throw new LogicException(sprintf('The #[DateOnly] column [%s] on [%s] must be typed as [%s].', $name, $columns, BaseCarbonImmutable::class));
                }

                $kinds[$name] = self::DATE;
                $casts[$name] = 'date';
            } elseif ($encrypted) {
                $kinds[$name] = self::CAST;
                // The object types take the class casts, so an encrypted collection is cached and saved like a plain one.
                $casts[$name] = match (true) {
                    $type === 'string' => 'encrypted',
                    $type === 'array' => 'encrypted:array',
                    $type === ArrayObject::class => AsEncryptedArrayObject::class,
                    $type === Collection::class => AsEncryptedCollection::class,
                    is_subclass_of($type, Collection::class) && (new ReflectionClass($type))->isInstantiable() => AsEncryptedCollection::class . ':' . $type,
                    default => throw new LogicException(sprintf(
                        'The #[Encrypted] column [%s] on [%s] must be typed as string, array, [%s], or [%s] or a subclass of it that can be built.',
                        $name,
                        $columns,
                        ArrayObject::class,
                        Collection::class,
                    )),
                };
            } elseif ($hashed) {
                if ($type !== 'string') {
                    throw new LogicException(sprintf('The #[Hashed] column [%s] on [%s] must be typed as string.', $name, $columns));
                }

                $kinds[$name] = self::CAST;
                $casts[$name] = 'hashed';
            } elseif ($binary || $binaryUuid || $binaryUlid) {
                if ($type !== 'string') {
                    throw new LogicException(sprintf(
                        'The #[%s] column [%s] on [%s] must be typed as string.',
                        $binary ? 'Binary' : ($binaryUuid ? 'BinaryUuid' : 'BinaryUlid'),
                        $name,
                        $columns,
                    ));
                }

                $kinds[$name] = $binary ? self::BINARY : ($binaryUuid ? self::BINARY_UUID : self::BINARY_ULID);
                // Serialization, original values and plucked values still convert through the casts.
                $casts[$name] = $binary ? AsBinary::bytes() : ($binaryUuid ? AsBinary::uuid() : AsBinary::ulid());
                $binaryColumns[$name] = $kinds[$name];
            } elseif (isset(self::SCALARS[$type])) {
                $kinds[$name] = self::SCALARS[$type];
                $casts[$name] = $type;
            } elseif ($type === 'array') {
                $kinds[$name] = self::JSON;
                $casts[$name] = 'array';
            } elseif ($type === 'int|string') {
                $kinds[$name] = self::ID;
            } elseif ($isDate) {
                $kinds[$name] = self::DATETIME;
                $casts[$name] = 'datetime';
            } elseif (enum_exists($type)) {
                if (! is_subclass_of($type, BackedEnum::class)) {
                    throw new LogicException(sprintf('The enum column [%s] on [%s] must be a backed enum, or have a #[Cast].', $name, $columns));
                }

                // An enum that supplies its own cast, or serializes to an array, converts through the general methods.
                if (is_subclass_of($type, Castable::class) || is_subclass_of($type, Arrayable::class)) {
                    $kinds[$name] = self::CAST;
                } else {
                    $kinds[$name] = (string) (new ReflectionEnum($type))->getBackingType() === 'int' ? self::INT_ENUM : self::STRING_ENUM;
                    $enums[$name] = $type;
                }

                $casts[$name] = $type;
            } elseif (isset(self::IMPLIED_CASTS[$type])) {
                $kinds[$name] = self::CAST;
                $casts[$name] = self::IMPLIED_CASTS[$type];
            } elseif (is_subclass_of($type, Collection::class) && (new ReflectionClass($type))->isInstantiable()) {
                $kinds[$name] = self::CAST;
                $casts[$name] = AsCollection::class . ':' . $type;
            } elseif (is_a($type, Fluent::class, true)) {
                throw self::fluentColumnError($name, $columns);
            } else {
                throw new LogicException(sprintf(
                    'The column [%s] on [%s] needs a #[Cast] for its [%s] type. Dates are typed as [%s].',
                    $name,
                    $columns,
                    $type,
                    BaseCarbonImmutable::class,
                ));
            }

            if ($kinds[$name] === self::CAST) {
                // A write is checked against this type, so it has to name what the column holds.
                if (! isset(self::SCALARS[$type]) && $type !== 'array' && $type !== 'int|string' && ! class_exists($type) && ! interface_exists($type)) {
                    throw new LogicException(sprintf(
                        'The column [%s] on [%s] has a cast, so it must be typed as a class or as string, int, float, bool or array: [%s] does not say what it holds.',
                        $name,
                        $columns,
                        $type,
                    ));
                }

                $types[$name] = $type;

                self::ensureCastReturnsType($casts[$name], $type, $name, $columns);
            }

            $default = $property->getAttributes(DatabaseDefault::class) !== [];
            $generated = $property->getAttributes(DatabaseGenerated::class) !== [];

            if ($default && $generated) {
                throw new LogicException(sprintf('The column [%s] on [%s] can have only one of #[DatabaseDefault] and #[DatabaseGenerated].', $name, $columns));
            }

            if (($encrypted || $hashed) && ($default || $generated)) {
                throw new LogicException(sprintf(
                    'The #[%s] column [%s] on [%s] cannot be #[DatabaseDefault] or #[DatabaseGenerated]: the database cannot produce its stored value.',
                    $encrypted ? 'Encrypted' : 'Hashed',
                    $name,
                    $columns,
                ));
            }

            if ($default) {
                $databaseDefaults[] = $name;
            } elseif ($generated) {
                $databaseGenerated[] = $name;
            }

            if (($key = $property->getAttributes(PrimaryKey::class)[0] ?? null) !== null) {
                if ($primaryKey !== null) {
                    throw new LogicException(sprintf('[%s] can mark only one column with #[PrimaryKey], and both [%s] and [%s] are marked.', $columns, $primaryKey, $name));
                }

                // Checked by kind, so a decimal, an enum, an int|string identifier and every cast are rejected.
                if ($nullable[$name] || ! in_array($kinds[$name], [self::INT, self::STRING, self::BINARY, self::BINARY_UUID, self::BINARY_ULID], true)) {
                    throw new LogicException(sprintf(
                        'The #[PrimaryKey] column [%s] on [%s] must be an int or a string that is not nullable. A string key can be #[Binary], #[BinaryUuid] or #[BinaryUlid], and no key can have #[Decimal], #[Encrypted], #[Hashed] or #[Cast].',
                        $name,
                        $columns,
                    ));
                }

                if ($default || $generated) {
                    throw new LogicException(sprintf('The #[PrimaryKey] column [%s] on [%s] cannot be #[DatabaseDefault] or #[DatabaseGenerated]. An int key the database numbers needs no other marker.', $name, $columns));
                }

                $numbered = $key->newInstance()->incrementing;

                if ($numbered === true && $kinds[$name] !== self::INT) {
                    throw new LogicException(sprintf('The #[PrimaryKey] column [%s] on [%s] is a string, and only an int key can be incrementing.', $name, $columns));
                }

                $primaryKey = $name;
                $incrementing = $kinds[$name] === self::INT && $numbered !== false;
            }

            // A hash or a decrypted secret must not reach a response, and JSON cannot carry bytes.
            if ($hashed || $encrypted || $binary) {
                if ($property->getAttributes(Hidden::class) !== []) {
                    throw new LogicException(sprintf(
                        'The #[%s] column [%s] on [%s] is always left out of the model\'s array and JSON forms, so it cannot also be #[Hidden].',
                        match (true) {
                            $hashed => 'Hashed',
                            $encrypted => 'Encrypted',
                            default => 'Binary',
                        },
                        $name,
                        $columns,
                    ));
                }

                $hidden[] = $name;
            } elseif ($property->getAttributes(Hidden::class) !== []) {
                $hidden[] = $name;
            }

            $marker = null;

            foreach ([CreatedAt::class => 'CreatedAt', UpdatedAt::class => 'UpdatedAt', DeletedAt::class => 'DeletedAt'] as $markerClass => $markerName) {
                if ($property->getAttributes($markerClass) === []) {
                    continue;
                }

                if ($marker !== null) {
                    throw new LogicException(sprintf('The column [%s] on [%s] can have only one of #[CreatedAt], #[UpdatedAt] and #[DeletedAt].', $name, $columns));
                }

                if ($timestamps[$markerName] !== null) {
                    throw new LogicException(sprintf('[%s] can mark only one column with #[%s], and both [%s] and [%s] are marked.', $columns, $markerName, $timestamps[$markerName], $name));
                }

                $marker = $markerName;
                $timestamps[$markerName] = $name;
            }

            if ($marker !== null) {
                if ($kinds[$name] !== self::DATETIME) {
                    throw new LogicException(sprintf('The #[%s] column [%s] on [%s] must be typed as [%s], without #[Cast] or #[DateOnly].', $marker, $name, $columns, BaseCarbonImmutable::class));
                }

                // The model writes these columns itself, so the database cannot own one.
                if ($generated) {
                    throw new LogicException(sprintf('The #[%s] column [%s] on [%s] is written by the model, so it cannot be #[DatabaseGenerated].', $marker, $name, $columns));
                }

                if ($marker === 'DeletedAt' && ! $nullable[$name]) {
                    throw new LogicException(sprintf('The #[DeletedAt] column [%s] on [%s] must be nullable: it is null until the row is deleted.', $name, $columns));
                }
            }

            if ($property->getAttributes(Fillable::class) !== []) {
                if ($generated) {
                    throw new LogicException(sprintf('The column [%s] on [%s] is #[DatabaseGenerated], so it cannot be #[Fillable].', $name, $columns));
                }

                // Request input never sets what the database or the model writes itself.
                if ($primaryKey === $name && $incrementing) {
                    throw new LogicException(sprintf('The #[PrimaryKey] column [%s] on [%s] is numbered by the database, so it cannot be #[Fillable]. Set it with forceFill() or forceCreate().', $name, $columns));
                }

                if ($marker !== null) {
                    throw new LogicException(sprintf('The #[%s] column [%s] on [%s] is written by the model, so it cannot be #[Fillable]. Set it with forceFill() or forceCreate().', $marker, $name, $columns));
                }

                $fillable[$name] = true;
            }

            $uuid = $property->getAttributes(Uuid::class)[0] ?? null;
            $ulid = $property->getAttributes(Ulid::class) !== [];

            if ($uuid !== null || $ulid) {
                $idMarker = $ulid ? 'Ulid' : 'Uuid';

                if ($uuid !== null && $ulid) {
                    throw new LogicException(sprintf('The column [%s] on [%s] can have only one of #[Uuid] and #[Ulid].', $name, $columns));
                }

                if ($nullable[$name] || ($kinds[$name] !== self::STRING && $kinds[$name] !== ($ulid ? self::BINARY_ULID : self::BINARY_UUID))) {
                    throw new LogicException(sprintf(
                        'The #[%s] column [%s] on [%s] must be a string that is not nullable, stored as it is or marked #[Binary%s].',
                        $idMarker,
                        $name,
                        $columns,
                        $idMarker,
                    ));
                }

                if ($default || $generated) {
                    throw new LogicException(sprintf('The #[%s] column [%s] on [%s] is filled by the model, so it cannot be #[DatabaseDefault] or #[DatabaseGenerated].', $idMarker, $name, $columns));
                }

                $version = $uuid?->newInstance()->version;

                if ($version !== null && $version !== 7 && $version !== 4) {
                    throw new LogicException(sprintf('The #[Uuid] column [%s] on [%s] can be version 7 or version 4, and [%d] was given.', $name, $columns, $version));
                }

                $generatedIds[$name] = $ulid ? self::ULID : ($version === 4 ? self::UUID_V4 : self::UUID_V7);
            }

            if ($property->hasDefaultValue()) {
                if ($default || $generated || $primaryKey === $name || isset($generatedIds[$name])) {
                    throw new LogicException(sprintf('The column [%s] on [%s] cannot have a default value: the database or the model supplies its value, or it is the key.', $name, $columns));
                }

                $defaults[$name] = self::storedDefault($property->getDefaultValue(), $name, $columns, $kinds[$name], $scales[$name] ?? 0);
            } elseif (! $nullable[$name] && ! $default && ! $generated && ! ($primaryKey === $name && $incrementing) && ! isset($generatedIds[$name])) {
                // The model fills a marked timestamp itself, unless timestamps are off for the call.
                if ($marker === null) {
                    $required[$name] = true;
                } else {
                    $requiredTimestamps[$name] = true;
                }
            }
        }

        return new self(
            $kinds,
            $nullable,
            $scales,
            $enums,
            $casts,
            $types,
            $databaseDefaults,
            $databaseGenerated,
            $primaryKey,
            $incrementing,
            $fillable,
            $hidden,
            $timestamps['CreatedAt'],
            $timestamps['UpdatedAt'],
            $timestamps['DeletedAt'],
            $generatedIds,
            $defaults,
            $required,
            $requiredTimestamps,
            $binaryColumns,
        );
    }

    /**
     * Create the exception for a column typed as a fluent object.
     *
     * @param class-string $columns
     */
    private static function fluentColumnError(string $name, string $columns): LogicException
    {
        return new LogicException(sprintf(
            'The column [%s] on [%s] cannot be a [%s], which does not say what the column holds. Type the column as array or [%s].',
            $name,
            $columns,
            Fluent::class,
            ArrayObject::class,
        ));
    }

    /**
     * Ensure a cast can return what its column's property type declares.
     *
     * Only a sure mismatch is rejected: two unrelated classes, two different scalar types, or a scalar and a class.
     *
     * @param class-string $columns
     *
     * @throws LogicException
     */
    private static function ensureCastReturnsType(string $cast, string $type, string $name, string $columns): void
    {
        $parts = explode(':', $cast, 2);
        $class = $parts[0];

        // A built-in cast name is not a class, and an enum that only serializes to an array converts as an enum.
        if (! class_exists($class) || (enum_exists($class) && ! is_subclass_of($class, Castable::class))) {
            return;
        }

        // A caster is only reflected here, so nothing is constructed beyond what castUsing() builds itself.
        try {
            $caster = is_subclass_of($class, Castable::class)
                ? $class::castUsing(isset($parts[1]) ? explode(',', $parts[1]) : [])
                : $class;
        } catch (InvalidArgumentException $exception) {
            // The cast names what is wrong with its arguments, but not the column that passed them.
            throw new LogicException(sprintf('The [%s] cast on the column [%s] of [%s] cannot be built: %s', $class, $name, $columns, $exception->getMessage()), previous: $exception);
        }

        if (is_subclass_of($caster, CastsInboundAttributes::class)) {
            throw new LogicException(sprintf(
                'The [%s] cast on the column [%s] of [%s] only converts writes, so a read would return the stored value whatever the column\'s type. Use Attribute::set() on the model, #[Hashed], or a cast that also reads.',
                $class,
                $name,
                $columns,
            ));
        }

        if (! is_subclass_of($caster, CastsAttributes::class)) {
            throw new LogicException(sprintf(
                'The [%s] cast on the column [%s] of [%s] must implement [%s].',
                $class,
                $name,
                $columns,
                CastsAttributes::class,
            ));
        }

        $method = new ReflectionMethod($caster, 'get');
        $return = $method->getReturnType();

        foreach ($return instanceof ReflectionUnionType ? $return->getTypes() : [$return] as $member) {
            // No declared type, or an intersection, cannot be judged.
            if (! $member instanceof ReflectionNamedType) {
                return;
            }

            $returned = match ($member->getName()) {
                'null' => null,
                'self', 'static' => $method->getDeclaringClass()->getName(),
                'parent' => (string) get_parent_class($method->getDeclaringClass()->getName()),
                default => $member->getName(),
            };

            if ($returned !== null && ! self::typesAreDistinct($returned, $type)) {
                return;
            }
        }

        throw new LogicException(sprintf(
            'The [%s] cast on the column [%s] of [%s] returns [%s], and the property is typed [%s].',
            $class,
            $name,
            $columns,
            (string) $return,
            $type,
        ));
    }

    /**
     * Determine whether no value can be of both a cast's returned type and a property's declared type.
     */
    private static function typesAreDistinct(string $returned, string $type): bool
    {
        $returnedScalar = isset(self::SCALARS[$returned]) || $returned === 'array';
        $typeScalar = isset(self::SCALARS[$type]) || $type === 'array' || $type === 'int|string';

        if ($returnedScalar && $typeScalar) {
            return $type === 'int|string' ? $returned !== 'int' && $returned !== 'string' : $returned !== $type;
        }

        if ($returnedScalar || $typeScalar) {
            $other = $returnedScalar ? $type : $returned;

            return class_exists($other) || interface_exists($other);
        }

        // An interface can be implemented by a subclass of either side, so only two classes are compared.
        return class_exists($returned) && class_exists($type) && ! is_a($returned, $type, true) && ! is_a($type, $returned, true);
    }

    /**
     * Get the stored form of a column's default value.
     *
     * @param class-string $columns
     * @param non-negative-int $scale
     *
     * @throws LogicException
     */
    private static function storedDefault(mixed $value, string $name, string $columns, int $kind, int $scale): mixed
    {
        if ($value === null) {
            throw new LogicException(sprintf('The column [%s] on [%s] cannot default to null: a nullable column is null until it is set.', $name, $columns));
        }

        switch ($kind) {
            case self::CAST:
                throw new LogicException(sprintf('The column [%s] on [%s] is stored through a cast, #[Encrypted] or #[Hashed], so its default cannot be worked out without a model. Set it in a creating hook.', $name, $columns));
            case self::FLOAT:
                return (float) $value;
            case self::STRING_ENUM:
            case self::INT_ENUM:
                return $value->value;
            case self::JSON:
                if (($encoded = Json::encode($value)) === false) {
                    throw new LogicException(sprintf('The default of the column [%s] on [%s] cannot be encoded as JSON.', $name, $columns));
                }

                return $encoded;
            case self::BINARY_UUID:
            case self::BINARY_ULID:
                return self::binaryIdBytes($kind, $value) ?? throw new LogicException(sprintf(
                    'The default of the column [%s] on [%s] must be a %s written as text.',
                    $name,
                    $columns,
                    $kind === self::BINARY_UUID ? 'UUID' : 'ULID',
                ));
            case self::DECIMAL:
                // The default is the stored value, so it is written the way the column stores it.
                try {
                    $stored = (string) BigDecimal::of($value)->toScale($scale, RoundingMode::Unnecessary);
                } catch (BrickMathException) {
                    $stored = null;
                }

                if ($stored !== $value) {
                    throw new LogicException(sprintf('The default of the #[Decimal] column [%s] on [%s] must be a number written with %d decimal places.', $name, $columns, $scale));
                }

                return $value;
            default:
                return $value;
        }
    }

    /**
     * Get the kind of identifier the model generates for its key, or null when the key is not a marked UUID or ULID.
     */
    public function keyIdKind(): ?int
    {
        return $this->generatedIds[$this->primaryKey ?? ''] ?? null;
    }

    /**
     * Get the bytes a binary identifier column stores for an identifier written as text, or null when the text is not one.
     */
    public static function binaryIdBytes(int $kind, string $text): ?string
    {
        return $kind === self::BINARY_UUID ? BinaryCodec::uuidToBytes($text) : BinaryCodec::ulidToBytes($text);
    }

    /**
     * Get the type a written value must have for a column, as an error message names it.
     */
    public function acceptedType(string $name): string
    {
        return match ($this->kinds[$name]) {
            self::INT => 'int',
            self::FLOAT => 'float',
            self::BOOL => 'bool',
            self::STRING, self::DECIMAL, self::BINARY, self::BINARY_UUID, self::BINARY_ULID => 'string',
            self::JSON => 'array',
            self::DATETIME, self::DATE => DateTimeInterface::class,
            self::STRING_ENUM, self::INT_ENUM => $this->enums[$name],
            self::ID => 'int|string',
            default => $this->types[$name],
        };
    }

    /**
     * Get the name of a column's declared type and whether it accepts null.
     *
     * @return array{string, bool}
     *
     * @throws LogicException
     */
    private static function declaredType(ReflectionProperty $property, string $columns): array
    {
        $type = $property->getType();

        if ($type instanceof ReflectionNamedType) {
            return [$type->getName(), $type->allowsNull()];
        }

        if ($type instanceof ReflectionUnionType) {
            $names = [];

            foreach ($type->getTypes() as $member) {
                $name = $member instanceof ReflectionNamedType ? $member->getName() : null;

                // A member without a name, such as an intersection, fails the comparison below.
                if ($name !== 'null') {
                    $names[] = (string) $name;
                }
            }

            sort($names);

            if ($names === ['int', 'string']) {
                return ['int|string', $type->allowsNull()];
            }
        }

        throw new LogicException(sprintf(
            'The column [%s] on [%s] must declare one type, or [int|string] for an identifier that holds either.',
            $property->getName(),
            $columns,
        ));
    }
}
