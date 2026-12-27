<?php

declare(strict_types=1);

namespace Hypervel\Database\Console;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException as BrickMathException;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Hypervel\Database\Eloquent\Columns\Binary;
use Hypervel\Database\Eloquent\Columns\CreatedAt;
use Hypervel\Database\Eloquent\Columns\DatabaseDefault;
use Hypervel\Database\Eloquent\Columns\DatabaseGenerated;
use Hypervel\Database\Eloquent\Columns\DateOnly;
use Hypervel\Database\Eloquent\Columns\Decimal;
use Hypervel\Database\Eloquent\Columns\DeletedAt;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Columns\UpdatedAt;
use Hypervel\Support\Number;

use function array_column;
use function array_map;
use function in_array;
use function is_finite;
use function is_numeric;
use function preg_match;
use function sprintf;
use function strpbrk;
use function var_export;

/**
 * How a columns class declares one table column, as far as the table can say.
 *
 * It is what make:columns writes for the column and what model:verify-schema prints for one that is not declared.
 *
 * @internal
 */
class ColumnDeclaration
{
    /**
     * The kind of value each database column type stores, by the type name the schema builder reports.
     *
     * A type missing here, such as a spatial type, is not compared.
     */
    public const array STORED_VALUES = [
        'tinyint' => 'integer', 'smallint' => 'integer', 'mediumint' => 'integer', 'int' => 'integer',
        'integer' => 'integer', 'bigint' => 'integer', 'int2' => 'integer', 'int4' => 'integer',
        'int8' => 'integer', 'year' => 'integer',
        'float' => 'float', 'double' => 'float', 'real' => 'float', 'float4' => 'float', 'float8' => 'float',
        'decimal' => 'decimal', 'numeric' => 'decimal',
        'bool' => 'boolean', 'boolean' => 'boolean',
        'datetime' => 'datetime', 'timestamp' => 'datetime', 'timestamptz' => 'datetime',
        'date' => 'date',
        'json' => 'json', 'jsonb' => 'json',
        'char' => 'text', 'varchar' => 'text', 'bpchar' => 'text', 'text' => 'text', 'tinytext' => 'text',
        'mediumtext' => 'text', 'longtext' => 'text', 'citext' => 'text', 'uuid' => 'text', 'enum' => 'text',
        'set' => 'text', 'inet' => 'text', 'cidr' => 'text', 'macaddr' => 'text', 'macaddr8' => 'text',
        'time' => 'text', 'timetz' => 'text',
        'binary' => 'binary', 'varbinary' => 'binary', 'blob' => 'binary', 'tinyblob' => 'binary',
        'mediumblob' => 'binary', 'longblob' => 'binary', 'bytea' => 'binary',
    ];

    /**
     * The marker each timestamp column gets, by the name timestamps() and softDeletes() give it.
     */
    protected const array TIMESTAMP_MARKERS = [
        'created_at' => CreatedAt::class,
        'updated_at' => UpdatedAt::class,
        'deleted_at' => DeletedAt::class,
    ];

    /**
     * Create a new column declaration instance.
     *
     * @param list<string> $markers the marker attributes as written, such as #[Decimal(2)]
     * @param string $property the property as written, with no type when the table cannot decide it
     * @param null|string $choices the table type and what to decide, when the table cannot decide the type
     * @param list<class-string> $imports the classes the declaration uses
     */
    public function __construct(
        public readonly array $markers,
        public readonly string $property,
        public readonly ?string $choices,
        public readonly array $imports,
    ) {
    }

    /**
     * Get the declaration of a table column.
     *
     * @param array{name: string, type_name: string, type: string, nullable: bool, default: null|string, default_literal: null|string, auto_increment: bool, generation: null|array{type: null|string, expression: null|string}} $column
     */
    public static function for(array $column, bool $isKey): self
    {
        $fullType = $column['type'];
        $generated = $column['generation'] !== null;
        $type = $marker = $arguments = $choices = $scale = $default = null;

        switch (self::STORED_VALUES[$column['type_name']] ?? null) {
            case 'integer':
                // The type boolean() gives a column on MySQL, MariaDB and SQLite.
                $type = $fullType === 'tinyint(1)' ? 'bool' : 'int';
                break;
            case 'float':
                $type = 'float';
                break;
            case 'boolean':
                $type = 'bool';
                break;
            case 'text':
                $type = 'string';
                break;
            case 'json':
                $type = 'array';
                break;
            case 'datetime':
                $type = 'CarbonImmutable';
                $marker = self::TIMESTAMP_MARKERS[$column['name']] ?? null;

                // The model writes a marked column itself, and a deleted-at column is null until the row is deleted.
                if ($generated || ($marker === DeletedAt::class && ! $column['nullable'])) {
                    $marker = null;
                }

                break;
            case 'date':
                $type = 'CarbonImmutable';
                $marker = DateOnly::class;
                break;
            case 'decimal':
                if (($scale = self::decimalScale($fullType)) !== null) {
                    $type = 'string';
                    $marker = Decimal::class;
                    $arguments = "({$scale})";
                } else {
                    $choices = 'mark it #[Decimal(n)] with its number of decimal places, and type it string';
                }

                break;
            case 'binary':
                // Sixteen bytes can be an id, and so can a column that states no length.
                if (in_array($column['type_name'], ['tinyblob', 'mediumblob', 'longblob'], true)
                    || ! in_array(self::binaryLength($fullType), [null, 16], true)) {
                    $type = 'string';
                    $marker = Binary::class;
                } else {
                    $choices = 'mark it #[BinaryUuid] or #[BinaryUlid] if it holds one, or #[Binary] for other bytes, and type it string';
                }

                break;
            default:
                $choices = 'type it as what the application reads, with a #[Cast] class if the value needs converting';
        }

        $markers = [];

        // Written for any key the table has: one a model cannot use then fails at boot, where no marker would fail nowhere.
        if ($isKey) {
            $markers[] = [PrimaryKey::class, $type === 'int' && ! $column['auto_increment'] ? '(incrementing: false)' : ''];
        }

        if ($marker !== null) {
            $markers[] = [$marker, $arguments ?? ''];
        }

        if ($generated) {
            $markers[] = [DatabaseGenerated::class, ''];
        } elseif (! $isKey && ($column['auto_increment'] || $column['default'] !== null)) {
            // Only a default the model can send unchanged avoids a read after the insert.
            if ($column['default_literal'] !== null && ($marker === null || $marker === Decimal::class)) {
                $default = self::phpDefault($marker === null ? $type : 'decimal', $column['default_literal'], $scale ?? 0);
            }

            if ($default === null) {
                $markers[] = [DatabaseDefault::class, ''];
            }
        }

        return new self(
            array_map(static fn (array $marker): string => '#[' . class_basename($marker[0]) . $marker[1] . ']', $markers),
            sprintf(
                'public %s$%s%s;',
                $type === null ? '' : ($column['nullable'] ? '?' : '') . $type . ' ',
                $column['name'],
                $default === null ? '' : " = {$default}",
            ),
            $type === null ? sprintf('%s%s: %s', $fullType, $column['nullable'] ? ', nullable' : '', $choices) : null,
            [...array_column($markers, 0), ...($type === 'CarbonImmutable' ? [CarbonImmutable::class] : [])],
        );
    }

    /**
     * Get the PHP literal a property default is written as for a constant table default.
     *
     * Null means a property of that type cannot hold the default: a date, an array, a column
     * with a cast, text that is not a value of the type, or a string with a control character.
     *
     * @param null|string $type bool, decimal, float, int or string; any other type holds no default
     * @param string $literal the default's text, as the schema builder reports it in default_literal
     * @param non-negative-int $scale
     */
    public static function phpDefault(?string $type, string $literal, int $scale = 0): ?string
    {
        switch ($type) {
            case 'int':
                if ((string) (int) $literal !== $literal) {
                    return null;
                }

                // PHP reads the digits of the lowest int as a float before it applies the minus sign.
                return (int) $literal === PHP_INT_MIN ? 'PHP_INT_MIN' : $literal;
            case 'bool':
                return match ($literal) {
                    '1', 'true' => 'true',
                    '0', 'false' => 'false',
                    default => null,
                };
            case 'float':
                if (! is_numeric($literal) || ! is_finite($value = (float) $literal)) {
                    return null;
                }

                // var_export() rounds floats according to serialize_precision.
                $number = Number::toString($value);

                return strpbrk($number, '.e') === false ? $number . '.0' : $number;
            case 'decimal':
                // A #[Decimal] default is written with the column's scale, as it is stored.
                try {
                    return "'" . BigDecimal::of($literal)->toScale($scale, RoundingMode::Unnecessary) . "'";
                } catch (BrickMathException) {
                    return null;
                }
            case 'string':
                // A control character would be written into the source as it is, where an editor can change it.
                return preg_match('/[\x00-\x1f\x7f]/', $literal) === 1 ? null : var_export($literal, true);
            default:
                return null;
        }
    }

    /**
     * Get the scale a table column's full type states, or null when it states none.
     *
     * SQLite and a PostgreSQL numeric with no precision state none.
     *
     * @return null|non-negative-int
     */
    public static function decimalScale(string $type): ?int
    {
        /** @var null|non-negative-int $scale */
        $scale = preg_match('/\(\d+,\s*(\d+)\)/', $type, $matches) === 1 ? (int) $matches[1] : null;

        return $scale;
    }

    /**
     * Get the length a binary table column's full type states, or null when it states none.
     *
     * PostgreSQL and SQLite state none.
     */
    public static function binaryLength(string $type): ?int
    {
        return preg_match('/\((\d+)\)/', $type, $matches) === 1 ? (int) $matches[1] : null;
    }

    /**
     * Determine whether a table column's name can be the name of a property.
     */
    public static function canBeProperty(string $name): bool
    {
        return preg_match('/^[a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*$/', $name) === 1;
    }
}
