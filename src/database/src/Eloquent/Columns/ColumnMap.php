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
use Hypervel\Contracts\Support\Arrayable;
use Hypervel\Database\Eloquent\Casts\AsBinary;
use Hypervel\Database\Eloquent\Casts\Json;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Support\CarbonImmutable;
use LogicException;
use ReflectionClass;
use ReflectionEnum;
use ReflectionNamedType;
use ReflectionProperty;
use ReflectionUnionType;

use function enum_exists;
use function implode;
use function is_subclass_of;
use function sort;
use function sprintf;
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
     * Create a new column map instance.
     *
     * @param array<string, int> $kinds the kind of every declared column
     * @param array<string, bool> $nullable whether each column accepts null
     * @param array<string, int> $scales the scale of each decimal column
     * @param array<string, class-string<BackedEnum>> $enums the class of each enum column
     * @param array<string, string> $casts the cast of every column that converts its stored value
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
     */
    public function __construct(
        public readonly array $kinds,
        public readonly array $nullable,
        public readonly array $scales,
        public readonly array $enums,
        public readonly array $casts,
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
        if (! is_subclass_of($columns, Columns::class)) {
            throw new LogicException(sprintf('The columns class [%s] must extend [%s].', $columns, Columns::class));
        }

        $kinds = $nullable = $scales = $enums = $casts = $databaseDefaults = $databaseGenerated = $fillable = $hidden = $generatedIds = $defaults = $required = [];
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

            [$type, $nullable[$name]] = self::declaredType($property, $columns);

            $cast = $property->getAttributes(Cast::class)[0] ?? null;
            $decimal = $property->getAttributes(Decimal::class)[0] ?? null;
            $dateOnly = $property->getAttributes(DateOnly::class) !== [];
            $isDate = $type === BaseCarbonImmutable::class || $type === CarbonImmutable::class;

            if (($cast !== null ? 1 : 0) + ($decimal !== null ? 1 : 0) + ($dateOnly ? 1 : 0) > 1) {
                throw new LogicException(sprintf('The column [%s] on [%s] can have only one of #[Cast], #[Decimal] and #[DateOnly].', $name, $columns));
            }

            if ($cast !== null) {
                $cast = $cast->newInstance();
                // Cast names are matched as the model matches them, whatever their case.
                $castName = trim(strtolower($cast->type));

                if (isset(self::TYPED_CASTS[$castName])
                    || str_starts_with($castName, 'decimal:')
                    || (enum_exists($cast->type) && ! is_subclass_of($cast->type, Castable::class))) {
                    throw new LogicException(sprintf(
                        'The [%s] cast on the column [%s] of [%s] is declared by the property\'s type, not by #[Cast].',
                        $cast->type,
                        $name,
                        $columns,
                    ));
                }

                $kinds[$name] = self::CAST;
                $casts[$name] = $cast->arguments === [] ? $cast->type : $cast->type . ':' . implode(',', $cast->arguments);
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
            } else {
                throw new LogicException(sprintf(
                    'The column [%s] on [%s] needs a #[Cast] for its [%s] type. Dates are typed as [%s].',
                    $name,
                    $columns,
                    $type,
                    BaseCarbonImmutable::class,
                ));
            }

            // A binary cast changes how a string is stored, not what it holds, so such a column can still be a key or receive an id.
            $binaryFormat = $cast !== null && $type === 'string' && $cast->type === AsBinary::class ? ($cast->arguments[0] ?? null) : null;

            $default = $property->getAttributes(DatabaseDefault::class) !== [];
            $generated = $property->getAttributes(DatabaseGenerated::class) !== [];

            if ($default && $generated) {
                throw new LogicException(sprintf('The column [%s] on [%s] can have only one of #[DatabaseDefault] and #[DatabaseGenerated].', $name, $columns));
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

                // Checked by kind, so a decimal, an enum, an int|string identifier and every cast but a binary string are rejected.
                if ($nullable[$name] || ($kinds[$name] !== self::INT && $kinds[$name] !== self::STRING && $binaryFormat === null)) {
                    throw new LogicException(sprintf('The #[PrimaryKey] column [%s] on [%s] must be an int or a string that is not nullable.', $name, $columns));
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

            if ($property->getAttributes(Hidden::class) !== []) {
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

                if ($type !== 'string' || $nullable[$name] || ($kinds[$name] !== self::STRING && $binaryFormat !== strtolower($idMarker))) {
                    throw new LogicException(sprintf(
                        'The #[%s] column [%s] on [%s] must be a string that is not nullable, stored as text or with #[Cast(AsBinary::class, \'%s\')].',
                        $idMarker,
                        $name,
                        $columns,
                        strtolower($idMarker),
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
            } elseif (! $nullable[$name] && ! $default && ! $generated && ! ($primaryKey === $name && $incrementing) && $marker === null && ! isset($generatedIds[$name])) {
                $required[$name] = true;
            }
        }

        return new self(
            $kinds,
            $nullable,
            $scales,
            $enums,
            $casts,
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
        );
    }

    /**
     * Get the stored form of a column's default value.
     *
     * @param class-string $columns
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
                throw new LogicException(sprintf('The column [%s] on [%s] has a cast, so its default cannot be stored without a model. Set it in a creating hook.', $name, $columns));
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
     * Get the type a written value must have for a column, as an error message names it.
     */
    public function acceptedType(string $name): string
    {
        return match ($this->kinds[$name]) {
            self::INT => 'int',
            self::FLOAT => 'float',
            self::BOOL => 'bool',
            self::STRING, self::DECIMAL => 'string',
            self::JSON => 'array',
            self::DATETIME, self::DATE => DateTimeInterface::class,
            self::STRING_ENUM, self::INT_ENUM => $this->enums[$name],
            self::ID => 'int|string',
            default => 'mixed',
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
