<?php

declare(strict_types=1);

namespace Hypervel\Tests\Integration\Generators;

use Hypervel\Support\Facades\Date;
use Hypervel\Tests\Foundation\Modules\Concerns\CreatesTemporaryModules;

use function glob;

class ModelMakeCommandTest extends TestCase
{
    use CreatesTemporaryModules;

    protected array $files = [
        'app/Models/Foo.php',
        'app/Models/Foo/Bar.php',
        'app/Models/Aaa.php',
        'app/Models/Xxx.php',
        'app/Http/Controllers/FooController.php',
        'app/Http/Controllers/BarController.php',
        'app/Http/Requests/StoreFooRequest.php',
        'app/Http/Requests/UpdateFooRequest.php',
        'app/Policies/FooPolicy.php',
        'database/factories/FooFactory.php',
        'database/factories/Foo/BarFactory.php',
        'database/migrations/*_create_aaas_table.php',
        'database/migrations/*_create_foos_table.php',
        'database/migrations/*_create_xxxes_table.php',
        'database/seeders/FooSeeder.php',
        'tests/Feature/Models/FooTest.php',
        'tests/Feature/Http/Controllers/FooControllerTest.php',
    ];

    public function testItCanGenerateModelFile(): void
    {
        $this->artisan('make:model', ['name' => 'Foo'])
            ->expectsOutputToContain("php artisan make:columns 'App\\Models\\Foo'")
            ->assertExitCode(0);

        $this->assertFileContains([
            'namespace App\Models;',
            'use Hypervel\Database\Eloquent\Attributes\UseColumns;',
            'use Hypervel\Database\Eloquent\Model;',
            "#[UseColumns(FooColumns::class)]\nclass Foo extends Model\n{\n    protected ?string \$table = 'foos';\n}",
        ], 'app/Models/Foo.php');

        // The columns class is written from the table, by make:columns.
        $this->assertFilenameNotExists('app/Models/FooColumns.php');

        $this->assertFileDoesNotContains([
            '{{ factoryImport }}',
            'use Hypervel\Database\Eloquent\Attributes\UseFactory;',
            '{{ factory }}',
            '#[UseFactory(',
        ], 'app/Models/Foo.php');

        $this->assertFilenameNotExists('app/Http/Controllers/FooController.php');
        $this->assertFilenameNotExists('database/factories/FooFactory.php');
        $this->assertFilenameNotExists('database/seeders/FooSeeder.php');
        $this->assertFilenameNotExists('tests/Feature/Models/FooTest.php');
    }

    public function testItCanGenerateModelFileWithPivotOption(): void
    {
        $this->artisan('make:model', ['name' => 'Foo', '--pivot' => true])
            ->assertExitCode(0);

        $this->assertFileContains([
            'namespace App\Models;',
            'use Hypervel\Database\Eloquent\Relations\Pivot;',
            "#[UseColumns(FooColumns::class)]\nclass Foo extends Pivot\n{\n    protected ?string \$table = 'foo';\n}",
        ], 'app/Models/Foo.php');
    }

    public function testItCanGenerateModelFileWithPivotAndFactoryOptions(): void
    {
        $this->artisan('make:model', ['name' => 'Foo', '--pivot' => true, '--factory' => true])
            ->assertExitCode(0);

        $this->assertFileContains([
            'namespace App\Models;',
            'use Database\Factories\FooFactory;',
            'use Hypervel\Database\Eloquent\Attributes\UseFactory;',
            'use Hypervel\Database\Eloquent\Relations\Pivot;',
            "#[UseColumns(FooColumns::class)]\n#[UseFactory(FooFactory::class)]\nclass Foo extends Pivot",
        ], 'app/Models/Foo.php');

        $this->assertFileNotContains([
            '{{ factoryImport }}',
            '{{ factory }}',
        ], 'app/Models/Foo.php');

        $this->assertFilenameExists('database/factories/FooFactory.php');
    }

    public function testItCanGenerateModelFileWithMorphPivotOption(): void
    {
        $this->artisan('make:model', ['name' => 'Foo', '--morph-pivot' => true])
            ->assertExitCode(0);

        $this->assertFileContains([
            'namespace App\Models;',
            'use Hypervel\Database\Eloquent\Relations\MorphPivot;',
            "#[UseColumns(FooColumns::class)]\nclass Foo extends MorphPivot\n{\n    protected ?string \$table = 'foos';\n}",
        ], 'app/Models/Foo.php');
    }

    public function testItCanGenerateModelFileWithMorphPivotAndFactoryOptions(): void
    {
        $this->artisan('make:model', ['name' => 'Foo', '--morph-pivot' => true, '--factory' => true])
            ->assertExitCode(0);

        $this->assertFileContains([
            'namespace App\Models;',
            'use Database\Factories\FooFactory;',
            'use Hypervel\Database\Eloquent\Attributes\UseFactory;',
            'use Hypervel\Database\Eloquent\Relations\MorphPivot;',
            "#[UseColumns(FooColumns::class)]\n#[UseFactory(FooFactory::class)]\nclass Foo extends MorphPivot",
        ], 'app/Models/Foo.php');

        $this->assertFileNotContains([
            '{{ factoryImport }}',
            '{{ factory }}',
        ], 'app/Models/Foo.php');

        $this->assertFilenameExists('database/factories/FooFactory.php');
    }

    public function testItCanGenerateModelFileWithControllerOption(): void
    {
        $this->artisan('make:model', ['name' => 'Foo', '--controller' => true])
            ->assertExitCode(0);

        $this->assertFileContains([
            'namespace App\Models;',
            'use Hypervel\Database\Eloquent\Model;',
            'class Foo extends Model',
        ], 'app/Models/Foo.php');

        $this->assertFileContains([
            'namespace App\Http\Controllers;',
            'use Hypervel\Http\Request;',
            'class FooController',
        ], 'app/Http/Controllers/FooController.php');

        $this->assertFileNotContains([
            'use App\Models\Foo;',
            'public function index()',
            'public function create()',
            'public function store(Request $request)',
            'public function show(Foo $foo)',
            'public function edit(Foo $foo)',
            'public function update(Request $request, Foo $foo)',
            'public function destroy(Foo $foo)',
        ], 'app/Http/Controllers/FooController.php');

        $this->assertFilenameNotExists('database/factories/FooFactory.php');
        $this->assertFilenameNotExists('database/seeders/FooSeeder.php');
    }

    public function testItCanGenerateModelFileWithFactoryOption(): void
    {
        $this->artisan('make:model', ['name' => 'Foo', '--factory' => true])
            ->assertExitCode(0);

        $this->assertFileContains([
            'namespace App\Models;',
            "use Database\\Factories\\FooFactory;\nuse Hypervel\\Database\\Eloquent\\Attributes\\UseColumns;\nuse Hypervel\\Database\\Eloquent\\Attributes\\UseFactory;\nuse Hypervel\\Database\\Eloquent\\Model;",
            "#[UseColumns(FooColumns::class)]\n#[UseFactory(FooFactory::class)]\nclass Foo extends Model\n{\n    protected ?string \$table = 'foos';\n}",
        ], 'app/Models/Foo.php');

        $this->assertFileNotContains([
            '{{ factoryImport }}',
            '{{ factory }}',
        ], 'app/Models/Foo.php');

        $this->assertFilenameNotExists('app/Http/Controllers/FooController.php');
        $this->assertFilenameExists('database/factories/FooFactory.php');
        $this->assertFilenameNotExists('database/seeders/FooSeeder.php');
    }

    public function testItCanGenerateModelFileWithFactoryOptionForDeepFolder(): void
    {
        $this->artisan('make:model', ['name' => 'Foo/Bar', '--factory' => true])
            ->assertExitCode(0);

        $this->assertFileContains([
            'namespace App\Models\Foo;',
            'use Database\Factories\Foo\BarFactory;',
            'use Hypervel\Database\Eloquent\Attributes\UseFactory;',
            'use Hypervel\Database\Eloquent\Model;',
            "#[UseColumns(BarColumns::class)]\n#[UseFactory(BarFactory::class)]\nclass Bar extends Model",
            "protected ?string \$table = 'bars';",
        ], 'app/Models/Foo/Bar.php');

        $this->assertFileNotContains([
            '{{ factoryImport }}',
            '{{ factory }}',
        ], 'app/Models/Foo/Bar.php');

        $this->assertFilenameNotExists('app/Http/Controllers/Foo/BarController.php');
        $this->assertFilenameExists('database/factories/Foo/BarFactory.php');
        $this->assertFilenameNotExists('database/seeders/Foo/BarSeeder.php');
    }

    public function testQualifiedModelNameUsesTheSameFactoryAsItsShortName(): void
    {
        $this->artisan('make:model', ['name' => 'App\Models\Foo', '--factory' => true])
            ->assertExitCode(0);

        $this->assertFileContains(['use Database\Factories\FooFactory;'], 'app/Models/Foo.php');
        $this->assertFileContains([
            'protected ?string $model = \App\Models\Foo::class;',
        ], 'database/factories/FooFactory.php');
    }

    public function testItGeneratesModelWithUseFactoryAttributeWhenUsingAllOption(): void
    {
        $this->artisan('make:model', ['name' => 'Foo', '--all' => true])
            ->expectsQuestion('A App\Models\Foo model does not exist. Do you want to generate it?', false)
            ->assertExitCode(0);

        $this->assertFileContains([
            'namespace App\Models;',
            'use Database\Factories\FooFactory;',
            'use Hypervel\Database\Eloquent\Attributes\UseFactory;',
            'use Hypervel\Database\Eloquent\Model;',
            "#[UseFactory(FooFactory::class)]\nclass Foo extends Model",
        ], 'app/Models/Foo.php');

        $this->assertFileNotContains([
            '{{ factoryImport }}',
            '{{ factory }}',
        ], 'app/Models/Foo.php');

        $this->assertFilenameExists('app/Http/Controllers/FooController.php');
        $this->assertFilenameExists('database/factories/FooFactory.php');
        $this->assertFilenameExists('database/seeders/FooSeeder.php');
        $this->assertMigrationFileExists('create_foos_table.php');
    }

    public function testItCanGenerateModelFileWithMigrationOption(): void
    {
        $this->artisan('make:model', ['name' => 'Foo', '--migration' => true])
            ->assertExitCode(0);

        $this->assertFileContains([
            'namespace App\Models;',
            'use Hypervel\Database\Eloquent\Model;',
            'class Foo extends Model',
        ], 'app/Models/Foo.php');

        $this->assertMigrationFileContains([
            'use Hypervel\Database\Migrations\Migration;',
            'return new class extends Migration',
            'Schema::create(\'foos\', function (Blueprint $table) {',
        ], 'create_foos_table.php');

        $this->assertFilenameNotExists('app/Http/Controllers/FooController.php');
        $this->assertFilenameNotExists('database/factories/FooFactory.php');
        $this->assertFilenameNotExists('database/seeders/FooSeeder.php');
    }

    public function testItPreservesMigrationGenerationOrderForModelsCreatedWithinTheSameSecond(): void
    {
        Date::setTestNow('2026-07-13 15:54:55');

        $this->artisan('make:model', ['name' => 'Xxx', '--migration' => true])
            ->assertExitCode(0);

        $this->artisan('make:model', ['name' => 'Aaa', '--migration' => true])
            ->assertExitCode(0);

        $this->assertFilenameExists('database/migrations/2026_07_13_155455_create_xxxes_table.php');
        $this->assertFilenameExists('database/migrations/2026_07_13_155456_create_aaas_table.php');
    }

    public function testItCanGenerateModelFileWithSeederOption(): void
    {
        $this->artisan('make:model', ['name' => 'Foo', '--seed' => true])
            ->assertExitCode(0);

        $this->assertFileContains([
            'namespace App\Models;',
            'use Hypervel\Database\Eloquent\Model;',
            'class Foo extends Model',
        ], 'app/Models/Foo.php');

        $this->assertFilenameNotExists('app/Http/Controllers/FooController.php');
        $this->assertFilenameNotExists('database/factories/FooFactory.php');
        $this->assertFilenameExists('database/seeders/FooSeeder.php');
    }

    public function testItCanGenerateNestedModelFileWithControllerOption(): void
    {
        $this->artisan('make:model', ['name' => 'Foo/Bar', '--controller' => true])
            ->assertExitCode(0);

        $this->assertFileContains([
            'namespace App\Models\Foo;',
            'use Hypervel\Database\Eloquent\Model;',
            'class Bar extends Model',
        ], 'app/Models/Foo/Bar.php');

        $this->assertFileContains([
            'namespace App\Http\Controllers;',
            'use Hypervel\Http\Request;',
            'class BarController',
        ], 'app/Http/Controllers/BarController.php');

        $this->assertFilenameNotExists('database/factories/FooFactory.php');
        $this->assertFilenameNotExists('database/seeders/FooSeeder.php');
    }

    public function testItCanGenerateModelFileWithTest(): void
    {
        $this->artisan('make:model', ['name' => 'Foo', '--test' => true])
            ->assertExitCode(0);

        $this->assertFileContains([
            'namespace App\Models;',
            'use Hypervel\Database\Eloquent\Model;',
            'class Foo extends Model',
        ], 'app/Models/Foo.php');

        $this->assertFilenameNotExists('app/Http/Controllers/FooController.php');
        $this->assertFilenameNotExists('database/factories/FooFactory.php');
        $this->assertFilenameNotExists('database/seeders/FooSeeder.php');
        $this->assertFilenameExists('tests/Feature/Models/FooTest.php');
    }

    public function testItGeneratesPhpUnitTestsForTheModelAndController(): void
    {
        $this->artisan('make:model', ['name' => 'Foo', '--controller' => true, '--phpunit' => true])
            ->assertExitCode(0);

        $this->assertFilenameExists('tests/Feature/Models/FooTest.php');
        $this->assertFilenameExists('tests/Feature/Http/Controllers/FooControllerTest.php');
    }

    public function testItAsksForAdditionalComponentsForExistingModel(): void
    {
        $this->artisan('make:model', ['name' => 'Foo'])
            ->assertExitCode(0);

        $this->artisan('make:model', ['name' => 'Foo'])
            ->assertExitCode(0)
            ->expectsConfirmation('Do you want to generate additional components for the model?', 'yes')
            ->expectsQuestion('Would you like any of the following?', []);
    }

    public function testItCanGenerateModelAndCompanionFilesForAModule(): void
    {
        $module = $this->createTemporaryModule();

        // Without src/Models, the model is generated directly in the module root namespace.
        $this->artisan('make:model', ['name' => 'Category', '--module' => $module->name])
            ->assertExitCode(0);

        $categoryPath = $module->sourcePath('Category.php');
        $this->assertFileExists($categoryPath);
        $this->assertStringContainsString('namespace Modules\Shop;', file_get_contents($categoryPath));

        $this->artisan('make:model', [
            'name' => 'Models/Factory.php',
            '--module' => $module->name,
            '--factory' => true,
            '--policy' => true,
        ])->expectsOutputToContain("php artisan make:columns 'Modules\\Shop\\Models\\Factory'")
            ->assertExitCode(0);

        $this->assertStringContainsString('use Modules\Shop\Database\Factories\FactoryFactory;', file_get_contents($module->sourcePath('Models/Factory.php')));
        $this->assertStringContainsString('use Modules\Shop\Models\Factory;', file_get_contents($module->sourcePath('Policies/FactoryPolicy.php')));
        $factory = file_get_contents($module->path('database/factories/FactoryFactory.php'));
        $this->assertStringContainsString('class FactoryFactory extends Factory', $factory);
        $this->assertStringContainsString('protected ?string $model = \Modules\Shop\Models\Factory::class;', $factory);

        $this->artisan('make:model', [
            'name' => 'Post',
            '--all' => true,
            '--test' => true,
            '--module' => $module->name,
        ])
            ->expectsQuestion('A Modules\Shop\Models\Post model does not exist. Do you want to generate it?', false)
            ->assertExitCode(0);

        $modelContents = file_get_contents($module->sourcePath('Models/Post.php'));
        $this->assertStringContainsString('namespace Modules\Shop\Models;', $modelContents);
        $this->assertStringContainsString('use Modules\Shop\Database\Factories\PostFactory;', $modelContents);
        $this->assertStringContainsString("#[UseFactory(PostFactory::class)]\nclass Post extends Model", $modelContents);

        $this->assertFileExists($module->path('database/factories/PostFactory.php'));
        $this->assertFileExists($module->path('database/seeders/PostSeeder.php'));
        $this->assertNotEmpty(glob($module->path('database/migrations/*_create_posts_table.php')));
        $this->assertFileExists($module->sourcePath('Http/Controllers/PostController.php'));
        $this->assertFileExists($module->sourcePath('Http/Requests/StorePostRequest.php'));
        $this->assertFileExists($module->sourcePath('Http/Requests/UpdatePostRequest.php'));
        $this->assertFileExists($module->sourcePath('Policies/PostPolicy.php'));

        $testContents = file_get_contents($module->path('tests/Feature/Models/PostTest.php'));
        $this->assertStringContainsString('namespace Modules\Shop\Tests\Feature\Models;', $testContents);
    }
}
