<?php

declare(strict_types=1);

namespace Hypervel\Database\Console;

use Hypervel\Console\Command;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Filesystem\Filesystem;
use ReflectionClass;

use function array_map;
use function array_unique;
use function class_exists;
use function count;
use function dirname;
use function implode;
use function is_subclass_of;
use function ltrim;
use function sort;
use function sprintf;

class ColumnsMakeCommand extends Command
{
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

        // @phpstan-ignore argument.type (A user-defined model has a source file.)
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
            if (! ColumnDeclaration::canBeProperty($column['name'])) {
                $this->fail("The table column [{$column['name']}] cannot be the name of a property, so a columns class cannot declare it.");
            }

            $declaration = ColumnDeclaration::for($column, $column['name'] === $key);
            $lines = [...$declaration->markers, $declaration->property];

            if ($declaration->choices !== null) {
                $undecided[] = $column['name'];
                $lines = ["// {$declaration->choices}.", ...$lines];
            }

            $properties[] = '    ' . implode("\n    ", $lines);
            $imports = [...$imports, ...$declaration->imports];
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
}
