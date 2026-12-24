<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Columns;

use BackedEnum;
use Carbon\CarbonImmutable as BaseCarbonImmutable;
use DateTimeInterface;
use Hypervel\Contracts\Database\Eloquent\Castable;
use Hypervel\Contracts\Support\Arrayable;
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
     */
    public function __construct(
        public readonly array $kinds,
        public readonly array $nullable,
        public readonly array $scales,
        public readonly array $enums,
        public readonly array $casts,
        public readonly array $databaseDefaults,
        public readonly array $databaseGenerated,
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

        $kinds = $nullable = $scales = $enums = $casts = $databaseDefaults = $databaseGenerated = [];

        foreach ((new ReflectionClass($columns))->getProperties() as $property) {
            $name = $property->getName();

            // PHP gives an untyped property a default of null, and its missing type is the error to report.
            if (! $property->isPublic() || $property->isStatic() || ($property->hasType() && $property->hasDefaultValue())) {
                throw new LogicException(sprintf(
                    'The column [%s] on [%s] must be a public, non-static property without a default value. Default values belong in the model\'s $attributes property.',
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
        }

        return new self($kinds, $nullable, $scales, $enums, $casts, $databaseDefaults, $databaseGenerated);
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
