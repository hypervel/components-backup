<?php

declare(strict_types=1);

namespace Hypervel\Database\Console;

use Hypervel\Console\Command;
use Hypervel\Database\Eloquent\Casts\AsEncryptedArrayObject;
use Hypervel\Database\Eloquent\Casts\AsEncryptedCollection;
use Hypervel\Database\Eloquent\Columns\ColumnMap;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\ModelDiscovery;
use LogicException;
use ReflectionClass;

use function array_column;
use function array_diff;
use function array_keys;
use function count;
use function in_array;
use function is_subclass_of;
use function str_starts_with;
use function strtoupper;

class VerifyModelSchemaCommand extends Command
{
    /**
     * The kind of value each database column type stores, by the type name the schema builder reports.
     *
     * A type missing here, such as a spatial type, is not compared.
     */
    protected const array STORED_VALUES = [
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
     * How a difference names each kind of declared column, and the stored values that suit it. A cast column suits any,
     * unless it is marked #[Encrypted] or #[Hashed].
     */
    protected const array DECLARED_KINDS = [
        ColumnMap::INT => ['an int', ['integer']],
        ColumnMap::FLOAT => ['a float', ['float', 'decimal']],
        ColumnMap::BOOL => ['a bool', ['boolean', 'integer']],
        ColumnMap::STRING => ['a string', ['text', 'binary']],
        ColumnMap::JSON => ['an array', ['json', 'text']],
        ColumnMap::DATETIME => ['a date and time', ['datetime']],
        ColumnMap::DATE => ['a date', ['date', 'datetime']],
        ColumnMap::DECIMAL => ['a decimal', ['decimal']],
        ColumnMap::STRING_ENUM => ['a string enum', ['text']],
        ColumnMap::INT_ENUM => ['an int enum', ['integer']],
        ColumnMap::ID => ['an int or string', ['integer', 'text', 'binary']],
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
                if (is_subclass_of($class, Model::class) && (new ReflectionClass($class))->isInstantiable() && $class::declaresColumns()) {
                    $differences = $this->differences(new $class);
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
    protected function differences(Model $model): array
    {
        $map = $model::columnMap();
        $table = $model->getTable();
        $schema = $model->getConnection()->getSchemaBuilder();
        $columns = $schema->getColumns($table);

        if ($columns === []) {
            return ["The table [{$table}] does not exist."];
        }

        $differences = [];
        $tableKey = null;
        $hasNonUniquePrimary = $keyIsUnique = false;

        // A key can be one column of the primary key, as on a partitioned table, or have a unique index
        // of its own. A partial index leaves rows out, so it makes nothing unique.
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

            if ($index['primary'] ? in_array($map->primaryKey, $index['columns'], true) : $index['columns'] === [$map->primaryKey]) {
                $keyIsUnique = true;
            }
        }

        // Leaving the marker off is how a model says it has no key, so the table is checked both ways.
        if ($map->primaryKey === null && $tableKey !== null) {
            $differences[] = "The column [{$tableKey}] is the primary key of the table, so it needs #[PrimaryKey].";
        } elseif ($map->primaryKey !== null && ! $hasNonUniquePrimary && ! $keyIsUnique) {
            $differences[] = "The column [{$map->primaryKey}] is marked #[PrimaryKey], but it is not in the table's primary key and has no unique index of its own.";
        }

        foreach ($columns as $column) {
            $name = $column['name'];
            $kind = $map->kinds[$name] ?? null;

            if ($kind === null) {
                $differences[] = "The table column [{$name}] is not declared.";

                continue;
            }

            $storedValue = self::STORED_VALUES[$column['type_name']] ?? null;

            if ($storedValue !== null && $kind !== ColumnMap::CAST) {
                [$declaredAs, $suitableValues] = self::DECLARED_KINDS[$kind];

                if (! in_array($storedValue, $suitableValues, true)) {
                    $differences[] = "The column [{$name}] is declared as {$declaredAs}, but its table column is [{$column['type_name']}].";
                }
            } elseif ($storedValue !== null && $storedValue !== 'text') {
                // The casts the column map gives a marked column, which stores text whatever its declared type.
                $cast = $map->casts[$name];
                $marker = match (true) {
                    $cast === 'hashed' => 'Hashed',
                    $cast === 'encrypted', $cast === 'encrypted:array', $cast === AsEncryptedArrayObject::class, str_starts_with($cast, AsEncryptedCollection::class) => 'Encrypted',
                    default => null,
                };

                if ($marker !== null) {
                    $differences[] = "The column [{$name}] is marked #[{$marker}], which stores text, but its table column is [{$column['type_name']}].";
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

            // MariaDB reports the default of a nullable column that has none as the text NULL.
            if ($column['generation'] === null
                && in_array($name, $map->databaseDefaults, true)
                && ! $column['auto_increment']
                && ($column['default'] === null || ($column['nullable'] && strtoupper($column['default']) === 'NULL'))) {
                $differences[] = "The column [{$name}] is marked #[DatabaseDefault], but its table column has no default.";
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
}
