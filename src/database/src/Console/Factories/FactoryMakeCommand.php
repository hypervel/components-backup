<?php

declare(strict_types=1);

namespace Hypervel\Database\Console\Factories;

use Hypervel\Console\GeneratorCommand;
use Hypervel\Support\Str;

use function array_keys;
use function array_values;
use function class_exists;
use function file_exists;
use function is_dir;
use function str_ends_with;
use function str_replace;
use function trim;

class FactoryMakeCommand extends GeneratorCommand
{
    /**
     * The name and signature of the console command.
     */
    protected ?string $signature = 'make:factory
                    {name : The name of the factory}
                    {--m|model= : The name of the model}';

    /**
     * The console command description.
     */
    protected string $description = 'Create a new model factory';

    /**
     * The type of class being generated.
     */
    protected string $type = 'Factory';

    /**
     * Get the stub file for the generator.
     */
    protected function getStub(): string
    {
        // The shipped stub names the model by its fully-qualified name. Importing it
        // would collide with the base Factory class or the generated factory for some model names.
        return $this->resolveStubPath('/stubs/factory.stub');
    }

    /**
     * Resolve the fully-qualified path to the stub.
     */
    protected function resolveStubPath(string $stub): string
    {
        return file_exists($customPath = $this->hypervel->basePath(trim($stub, '/')))
            ? $customPath
            : __DIR__ . $stub;
    }

    /**
     * Qualify the factory class, keeping a bare Factory as the model name.
     */
    protected function qualifyClass(string $name): string
    {
        if (! str_ends_with($name, 'Factory') || class_basename($name) === 'Factory') {
            $name .= 'Factory';
        }

        return parent::qualifyClass($name);
    }

    /**
     * Build the class with the given name.
     */
    protected function buildClass(string $name): string
    {
        $factory = Str::chopEnd(class_basename($name), 'Factory');
        $modelOption = $this->option('model');
        $namespaceModel = $modelOption ? $this->qualifyModel($modelOption) : $this->guessModelName($name);

        $model = class_basename($namespaceModel);

        $factoryNamespace = $this->localModule()?->namespace() . 'Database\Factories\\';
        $namespace = $this->getNamespace($factoryNamespace . Str::chopStart($name, $this->rootNamespace()));

        $replace = [
            '{{ factoryNamespace }}' => $namespace,
            "{{ modelProperty }}\n" => $modelOption ? "    protected ?string \$model = \\{$namespaceModel}::class;\n\n" : '',
            'NamespacedDummyModel' => $namespaceModel,
            '{{ namespacedModel }}' => $namespaceModel,
            '{{namespacedModel}}' => $namespaceModel,
            'DummyModel' => $model,
            '{{ model }}' => $model,
            '{{model}}' => $model,
            '{{ factory }}' => $factory,
            '{{factory}}' => $factory,
        ];

        return str_replace(
            array_keys($replace),
            array_values($replace),
            parent::buildClass($name)
        );
    }

    /**
     * Get the destination class path.
     */
    protected function getPath(string $name): string
    {
        $name = Str::chopStart($name, $this->rootNamespace());

        return $this->databasePath('factories/' . str_replace('\\', '/', $name) . '.php');
    }

    /**
     * Guess the model name from the Factory name or return a default model name.
     */
    protected function guessModelName(string $name): string
    {
        $modelName = $this->qualifyModel(Str::chopEnd(Str::chopStart($name, $this->rootNamespace()), 'Factory'));

        if (class_exists($modelName)) {
            return $modelName;
        }

        if (is_dir($this->sourcePath('Models'))) {
            return $this->rootNamespace() . 'Models\Model';
        }

        return $this->rootNamespace() . 'Model';
    }
}
