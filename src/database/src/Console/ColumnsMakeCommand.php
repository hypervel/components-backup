<?php

declare(strict_types=1);

namespace Hypervel\Database\Console;

use Carbon\CarbonImmutable;
use Hypervel\Console\Command;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\Binary;
use Hypervel\Database\Eloquent\Columns\CreatedAt;
use Hypervel\Database\Eloquent\Columns\DatabaseDefault;
use Hypervel\Database\Eloquent\Columns\DatabaseGenerated;
use Hypervel\Database\Eloquent\Columns\DateOnly;
use Hypervel\Database\Eloquent\Columns\Decimal;
use Hypervel\Database\Eloquent\Columns\DeletedAt;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Columns\UpdatedAt;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Filesystem\Filesystem;
use ReflectionClass;

use function array_column;
use function array_map;
use function array_unique;
use function class_exists;
use function count;
use function dirname;
use function implode;
use function in_array;
use function is_subclass_of;
use function ltrim;
use function preg_match;
use function sort;
use function sprintf;

class ColumnsMakeCommand extends Command
{
    /**
     * The marker each timestamp column gets, by the name timestamps() and softDeletes() give it.
     */
    protected const array TIMESTAMP_MARKERS = [
        'created_at' => CreatedAt::class,
        'updated_at' => UpdatedAt::class,
        'deleted_at' => DeletedAt::class,
    ];

    /**
     * The console command signature.
     */
    protected ?string $signature = 'make:columns
                {model : The class name of the model to write the columns class for}';

    /**
     * The console command description.
     */
    protected string $description = "Create a model's columns class from its database table";

    /**
     * Execute the console command.
     */
    public function handle(Filesystem $files): int
    {
        $model = $this->argument('model');

        $reflection = class_exists($model) && is_subclass_of($model, Model::class) ? new ReflectionClass($model) : null;

        if (! $reflection?->isInstantiable()) {
            $this->fail("[{$model}] is not a concrete model. Give the model's full class name.");
        }

        // Only the named class is read: a class a parent names belongs to the parent, beside its file.
        $attribute = $reflection->getAttributes(UseColumns::class)[0] ?? null;

        if ($attribute === null) {
            $this->fail(sprintf(
                '[%s] has no #[UseColumns] of its own. Add #[UseColumns(%sColumns::class)] to it, or run this command for the model that declares it.',
                $reflection->getName(),
                $reflection->getShortName(),
            ));
        }

        $columns = $attribute->newInstance()->class;
        $namespace = $reflection->getNamespaceName();
        $class = class_basename($columns);

        if (class_exists($columns)) {
            $this->fail("The columns class [{$columns}] already exists. Change it by hand: model:verify-schema lists how it differs from the table.");
        }

        if ($columns !== ltrim("{$namespace}\\{$class}", '\\')) {
            $this->fail("The columns class [{$columns}] is written beside its model, so it must be in the model's namespace.");
        }

        $path = dirname($reflection->getFileName()) . DIRECTORY_SEPARATOR . $class . '.php';

        if ($files->exists($path)) {
            $this->fail("The file [{$path}] already exists.");
        }

        // Building the model would boot it, and it cannot boot before its columns class exists.
        $instance = $reflection->newInstanceWithoutConstructor();
        $table = $instance->getTable();
        $schema = $instance->getConnection()->getSchemaBuilder();
        $tableColumns = $schema->getColumns($table);

        if ($tableColumns === []) {
            $this->fail("The table [{$table}] does not exist. Run its migration first.");
        }

        $key = null;

        foreach ($schema->getIndexes($table) as $index) {
            if ($index['primary'] && $index['unique'] && count($index['columns']) === 1) {
                $key = $index['columns'][0];
            }
        }

        $imports = [Columns::class];
        $properties = $undecided = [];

        foreach ($tableColumns as $column) {
            if (preg_match('/^[a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*$/', $column['name']) !== 1) {
                $this->fail("The table column [{$column['name']}] cannot be the name of a property, so a columns class cannot declare it.");
            }

            [$lines, $used, $decided] = $this->declaration($column, $column['name'] === $key);

            $properties[] = implode("\n", $lines);
            $imports = [...$imports, ...$used];

            if (! $decided) {
                $undecided[] = $column['name'];
            }
        }

        $imports = array_unique($imports);
        sort($imports);

        $files->put($path, sprintf(
            "<?php\n\ndeclare(strict_types=1);\n\n%s%s\n\nclass %s extends Columns\n{\n%s\n}\n",
            $namespace === '' ? '' : "namespace {$namespace};\n\n",
            implode("\n", array_map(static fn (string $import): string => "use {$import};", $imports)),
            $class,
            implode("\n\n", $properties),
        ));

        $this->components->info("Columns class [{$path}] created successfully.");

        if ($undecided !== []) {
            $this->components->warn('The table does not say what these columns hold. Each is written with no type and a comment that names the choices, and the model does not boot until each has a type:');
            $this->components->bulletList($undecided);
        }

        $this->components->info('A table does not say which columns are #[Fillable], #[Hidden], #[Encrypted] or #[Hashed], which hold an enum, or which the model fills with a #[Uuid] or #[Ulid]. Add those by hand.');

        return self::SUCCESS;
    }

    /**
     * Get the lines that declare a table column, the classes they use, and whether the table decides the column's type.
     *
     * @param array{name: string, type_name: string, type: string, nullable: bool, default: mixed, auto_increment: bool, generation: null|array{type: null|string, expression: null|string}} $column
     * @return array{list<string>, list<class-string>, bool}
     */
    protected function declaration(array $column, bool $isKey): array
    {
        $fullType = $column['type'];
        $generated = $column['generation'] !== null;
        $type = $marker = $arguments = $choices = null;

        switch (VerifyModelSchemaCommand::STORED_VALUES[$column['type_name']] ?? null) {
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
                if (($scale = VerifyModelSchemaCommand::decimalScale($fullType)) !== null) {
                    $type = 'string';
                    $marker = Decimal::class;
                    $arguments = "({$scale})";
                } else {
                    $choices = 'mark it #[Decimal(n)] with its number of decimal places, and type it string';
                }

                break;
            case 'binary':
                // Sixteen bytes can be an id, and PostgreSQL and SQLite report no length at all.
                if (in_array($column['type_name'], ['tinyblob', 'mediumblob', 'longblob'], true)
                    || (preg_match('/\((\d+)\)/', $fullType, $matches) === 1 && $matches[1] !== '16')) {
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
            $markers[] = [DatabaseDefault::class, ''];
        }

        $lines = [];

        if ($type === null) {
            $lines[] = sprintf('    // %s%s: %s.', $fullType, $column['nullable'] ? ', nullable' : '', $choices);
        }

        foreach ($markers as [$markerClass, $markerArguments]) {
            $lines[] = '    #[' . class_basename($markerClass) . $markerArguments . ']';
        }

        $lines[] = sprintf('    public %s$%s;', $type === null ? '' : ($column['nullable'] ? '?' : '') . $type . ' ', $column['name']);

        return [
            $lines,
            [...array_column($markers, 0), ...($type === 'CarbonImmutable' ? [CarbonImmutable::class] : [])],
            $type !== null,
        ];
    }
}
