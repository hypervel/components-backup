<?php

declare(strict_types=1);

namespace Hypervel\Database\Console;

use Hypervel\Console\Command;
use Hypervel\Database\Eloquent\Casts\AsArrayObject;
use Hypervel\Database\Eloquent\Casts\AsCollection;
use Hypervel\Database\Eloquent\Casts\AsEncryptedArrayObject;
use Hypervel\Database\Eloquent\Casts\AsEncryptedCollection;
use Hypervel\Database\Eloquent\Casts\AsEnumArrayObject;
use Hypervel\Database\Eloquent\Casts\AsEnumCollection;
use Hypervel\Database\Eloquent\Casts\AsHtmlString;
use Hypervel\Database\Eloquent\Casts\AsStringable;
use Hypervel\Database\Eloquent\Casts\AsUri;
use Hypervel\Database\Eloquent\Columns\ColumnMap;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\ModelDiscovery;
use LogicException;
use ReflectionClass;

use function array_column;
use function array_diff;
use function array_keys;
use function count;
use function explode;
use function implode;
use function in_array;
use function is_subclass_of;
use function sprintf;

class VerifyModelSchemaCommand extends Command
{
    /**
     * How a difference names each kind of declared column, and the stored values that suit it.
     */
    protected const array DECLARED_KINDS = [
        ColumnMap::INT => ['an int', ['integer']],
        ColumnMap::FLOAT => ['a float', ['float', 'decimal']],
        ColumnMap::BOOL => ['a bool', ['boolean', 'integer']],
        ColumnMap::STRING => ['a string', ['text']],
        ColumnMap::JSON => ['an array', ['json', 'text']],
        ColumnMap::DATETIME => ['a date and time', ['datetime']],
        ColumnMap::DATE => ['a date', ['date', 'datetime']],
        ColumnMap::DECIMAL => ['a decimal', ['decimal']],
        ColumnMap::STRING_ENUM => ['a string enum', ['text']],
        ColumnMap::INT_ENUM => ['an int enum', ['integer']],
        ColumnMap::ID => ['an int or string', ['integer', 'text']],
        ColumnMap::BINARY => ['bytes', ['binary']],
        ColumnMap::BINARY_UUID => ['a binary UUID', ['binary']],
        ColumnMap::BINARY_ULID => ['a binary ULID', ['binary']],
    ];

    /**
     * The marker that gives a column each built-in cast, or null when its type or a #[Cast] does, and what the cast stores.
     *
     * A cast class missing here, such as an application's own, suits any column.
     */
    protected const array BUILT_IN_CASTS = [
        'hashed' => ['Hashed', 'text'],
        'encrypted' => ['Encrypted', 'text'],
        AsEncryptedArrayObject::class => ['Encrypted', 'text'],
        AsEncryptedCollection::class => ['Encrypted', 'text'],
        AsStringable::class => [null, 'text'],
        AsHtmlString::class => [null, 'text'],
        AsUri::class => [null, 'text'],
        AsCollection::class => [null, 'JSON'],
        AsArrayObject::class => [null, 'JSON'],
        AsEnumCollection::class => [null, 'JSON'],
        AsEnumArrayObject::class => [null, 'JSON'],
    ];

    /**
     * The console command signature.
     */
    protected ?string $signature = 'model:verify-schema
                {model?* : Class names of the models to verify, instead of the models in the application and its modules}';

    /**
     * The console command description.
     */
    protected string $description = 'Verify that the columns models declare match their database tables';

    /**
     * Execute the console command.
     */
    public function handle(ModelDiscovery $models): int
    {
        $named = $this->argument('model');
        $verified = 0;
        $failed = false;

        foreach ($named ?: $models->discover() as $class) {
            try {
                if (is_subclass_of($class, Model::class) && (new ReflectionClass($class))->isInstantiable() && ($map = $class::columnMap()) !== null) {
                    $differences = $this->differences(new $class, $map);
                } elseif ($named) {
                    $differences = ['It is not a concrete model that declares its columns.'];
                } else {
                    continue;
                }
            } catch (LogicException $exception) {
                // A model whose declarations Eloquent rejects fails with that reason, and the rest are still verified.
                $differences = [$exception->getMessage()];
            }

            ++$verified;

            $this->components->twoColumnDetail($class, $differences === [] ? '<fg=green;options=bold>OK</>' : '<fg=red;options=bold>FAIL</>');

            if ($differences !== []) {
                $failed = true;
                $this->components->bulletList($differences);
            }
        }

        if ($verified === 0) {
            $this->components->info('No models that declare their columns were found.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Get the differences between the columns a model declares and the columns of its table.
     *
     * @return list<string>
     */
    protected function differences(Model $model, ColumnMap $map): array
    {
        $table = $model->getTable();
        $schema = $model->getConnection()->getSchemaBuilder();
        $columns = $schema->getColumns($table);

        if ($columns === []) {
            return ["The table [{$table}] does not exist."];
        }

        $differences = [];
        $tableKey = null;
        $hasNonUniquePrimary = $keyIsUnique = false;

        // A key is the table's primary key by itself, or has a unique index of its own. One column of a
        // composite primary key identifies no row alone: a save by it can write every row that shares
        // its value. A partial index leaves rows out, so it makes nothing unique.
        foreach ($schema->getIndexes($table) as $index) {
            // ClickHouse reports where its key columns sit without promising they are unique, so such a table is not judged.
            if ($index['primary'] && ! $index['unique']) {
                $hasNonUniquePrimary = true;

                continue;
            }

            if (! $index['unique'] || $index['partial']) {
                continue;
            }

            if ($index['primary'] && count($index['columns']) === 1) {
                $tableKey = $index['columns'][0];
            }

            if ($index['columns'] === [$map->primaryKey]) {
                $keyIsUnique = true;
            }
        }

        // Leaving the marker off is how a model says it has no key, so the table is checked both ways.
        if ($map->primaryKey === null && $tableKey !== null) {
            $differences[] = "The column [{$tableKey}] is the primary key of the table, so it needs #[PrimaryKey].";
        } elseif ($map->primaryKey !== null && ! $hasNonUniquePrimary && ! $keyIsUnique) {
            $differences[] = "The column [{$map->primaryKey}] is marked #[PrimaryKey], but it is not the table's primary key by itself and has no unique index of its own.";
        }

        foreach ($columns as $column) {
            $name = $column['name'];
            $kind = $map->kinds[$name] ?? null;

            if ($kind === null) {
                $differences[] = "The table column [{$name}] is not declared. " . $this->howToDeclare($column, $name === $tableKey);

                continue;
            }

            $storedValue = ColumnDeclaration::STORED_VALUES[$column['type_name']] ?? null;

            if ($storedValue !== null && $kind !== ColumnMap::CAST) {
                [$declaredAs, $suitableValues] = self::DECLARED_KINDS[$kind];

                if (! in_array($storedValue, $suitableValues, true)) {
                    $differences[] = "The column [{$name}] is declared as {$declaredAs}, but its table column is [{$column['type_name']}]."
                        . ($storedValue === 'binary' ? ' A column that holds bytes is marked #[Binary], #[BinaryUuid] or #[BinaryUlid].' : '');
                } elseif ($kind === ColumnMap::DECIMAL && ($scale = ColumnDeclaration::decimalScale($column['type'])) !== null && $scale !== $map->scales[$name]) {
                    $differences[] = "The column [{$name}] is marked #[Decimal({$map->scales[$name]})], but its table column has a scale of {$scale}.";
                } elseif (($kind === ColumnMap::BINARY_UUID || $kind === ColumnMap::BINARY_ULID) && ! in_array(ColumnDeclaration::binaryLength($column['type']), [null, 16], true)) {
                    $differences[] = "The column [{$name}] holds a binary id, which is 16 bytes, but its table column is [{$column['type']}].";
                }
            } elseif ($storedValue !== null) {
                // A cast's arguments follow its name, and say nothing about what it stores.
                $cast = explode(':', $map->casts[$name], 2)[0];
                [$marker, $stores] = self::BUILT_IN_CASTS[$cast] ?? [null, null];

                if ($stores !== null && ! in_array($storedValue, $stores === 'JSON' ? ['json', 'text'] : ['text'], true)) {
                    $differences[] = sprintf(
                        'The column [%s] is %s, which stores %s, but its table column is [%s].',
                        $name,
                        $marker === null ? "converted by [{$cast}]" : "marked #[{$marker}]",
                        $stores,
                        $column['type_name'],
                    );
                }
            }

            if ($map->nullable[$name] !== $column['nullable']) {
                $differences[] = $column['nullable']
                    ? "The column [{$name}] is nullable in the table, but is not declared nullable."
                    : "The column [{$name}] is declared nullable, but is not nullable in the table.";
            }

            $generated = in_array($name, $map->databaseGenerated, true);

            if ($column['generation'] !== null && ! $generated) {
                $differences[] = "The column [{$name}] is generated by the database, so it needs #[DatabaseGenerated].";
            } elseif ($column['generation'] === null && $generated) {
                $differences[] = "The column [{$name}] is marked #[DatabaseGenerated], but the database does not generate it.";
            }

            if ($column['generation'] === null && in_array($name, $map->databaseDefaults, true) && ! $column['auto_increment']) {
                if ($column['default'] === null) {
                    $differences[] = "The column [{$name}] is marked #[DatabaseDefault], but its table column has no default.";
                } elseif (($default = $this->constantDefault($model, $map, $name, $column['default_literal'])) !== null) {
                    $differences[] = "The column [{$name}] is marked #[DatabaseDefault], but its table default is a constant. Write it as the property's default, [= {$default}], so the model does not read the column back after an insert.";
                }
            }

            if ($name === $map->primaryKey && $map->incrementing !== $column['auto_increment']) {
                $differences[] = $column['auto_increment']
                    ? "The key [{$name}] auto-increments in the table, but it is marked #[PrimaryKey(incrementing: false)]."
                    : "The key [{$name}] does not auto-increment in the table, so it needs #[PrimaryKey(incrementing: false)].";
            }
        }

        foreach (array_diff(array_keys($map->kinds), array_column($columns, 'name')) as $name) {
            $differences[] = "The declared column [{$name}] is not in the table.";
        }

        return $differences;
    }

    /**
     * Get the property default that replaces #[DatabaseDefault] on a column whose table default is a constant.
     *
     * Null means the marker is right: the table default is an expression, or the column cannot have
     * a property default because of its type or because the model has an accessor for it.
     */
    protected function constantDefault(Model $model, ColumnMap $map, string $name, ?string $literal): ?string
    {
        if ($literal === null || $model->hasAttributeMutator($name)) {
            return null;
        }

        $kind = $map->kinds[$name];

        if ($kind === ColumnMap::STRING_ENUM || $kind === ColumnMap::INT_ENUM) {
            $case = $kind === ColumnMap::STRING_ENUM || (string) (int) $literal === $literal
                ? $map->enums[$name]::tryFrom($kind === ColumnMap::STRING_ENUM ? $literal : (int) $literal)
                : null;

            return $case === null ? null : class_basename($case) . '::' . $case->name;
        }

        return ColumnDeclaration::phpDefault(match ($kind) {
            ColumnMap::INT => 'int',
            ColumnMap::FLOAT => 'float',
            ColumnMap::BOOL => 'bool',
            ColumnMap::STRING => 'string',
            ColumnMap::DECIMAL => 'decimal',
            default => null,
        }, $literal, $map->scales[$name] ?? 0);
    }

    /**
     * Say how a columns class declares a table column it leaves out.
     *
     * @param array{name: string, type_name: string, type: string, nullable: bool, default: null|string, default_literal: null|string, auto_increment: bool, generation: null|array{type: null|string, expression: null|string}} $column
     */
    protected function howToDeclare(array $column, bool $isKey): string
    {
        if (! ColumnDeclaration::canBeProperty($column['name'])) {
            return 'Its name cannot be the name of a property, so a columns class cannot declare it.';
        }

        $declaration = ColumnDeclaration::for($column, $isKey);

        return $declaration->choices === null
            ? 'Declare it as: ' . implode(' ', [...$declaration->markers, $declaration->property])
            : "The table does not say what it holds ({$declaration->choices}).";
    }
}
