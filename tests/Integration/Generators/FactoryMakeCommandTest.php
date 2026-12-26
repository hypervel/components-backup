<?php

declare(strict_types=1);

namespace Hypervel\Tests\Integration\Generators;

use Hypervel\Filesystem\Filesystem;
use Hypervel\Tests\Foundation\Modules\Concerns\CreatesTemporaryModules;

class FactoryMakeCommandTest extends TestCase
{
    use CreatesTemporaryModules;

    protected array $files = [
        'database/factories/FactoryFactory.php',
        'database/factories/FooFactory.php',
        'database/factories/PlantFactory.php',
    ];

    public function testItCanGenerateFactoryFile(): void
    {
        $this->artisan('make:factory', ['name' => 'FooFactory'])
            ->assertExitCode(0);

        $this->assertFileContains([
            'namespace Database\Factories;',
            'use Hypervel\Database\Eloquent\Factories\Factory;',
            '@extends Factory<\App\Models\Model>',
            'class FooFactory extends Factory',
            'public function definition()',
        ], 'database/factories/FooFactory.php');
    }

    public function testItCanGenerateFactoryFileForModelsNamedLikeFactoryClasses(): void
    {
        $this->artisan('make:factory', ['name' => 'PlantFactory', '--model' => 'Factory'])
            ->assertExitCode(0);

        $this->assertFileContains([
            '@extends Factory<\App\Models\Factory>',
            'class PlantFactory extends Factory',
            'protected ?string $model = \App\Models\Factory::class;',
        ], 'database/factories/PlantFactory.php');
        $this->assertFileDoesNotContains([
            'use App\Models\Factory;',
        ], 'database/factories/PlantFactory.php');
        $this->assertPhpFileCompiles('database/factories/PlantFactory.php');

        $this->artisan('make:factory', ['name' => 'Factory'])
            ->assertExitCode(0);

        $this->assertFileContains(['class FactoryFactory extends Factory'], 'database/factories/FactoryFactory.php');
    }

    public function testItUsesTheExactModelClassOutsideTheApplicationNamespace(): void
    {
        $this->artisan('make:factory', ['name' => 'Foo', '--model' => '\Catalog\Models\Product'])
            ->assertExitCode(0);

        $this->assertFileContains([
            '@extends Factory<\Catalog\Models\Product>',
            'protected ?string $model = \Catalog\Models\Product::class;',
        ], 'database/factories/FooFactory.php');
    }

    public function testItCanGenerateFactoryFileForAModule(): void
    {
        $module = $this->createTemporaryModule();
        (new Filesystem)->ensureDirectoryExists($module->sourcePath('Models'));

        $this->artisan('make:factory', [
            'name' => 'OrderFactory',
            '--model' => 'Order',
            '--module' => $module->name,
        ])->assertExitCode(0);

        $path = $module->path('database/factories/OrderFactory.php');
        $this->assertFileExists($path);
        $contents = file_get_contents($path);
        $this->assertStringContainsString('namespace Modules\Shop\Database\Factories;', $contents);
        $this->assertStringContainsString('@extends Factory<\Modules\Shop\Models\Order>', $contents);
    }
}
