<?php

declare(strict_types=1);

namespace Hypervel\Tests\Integration\Routing;

use Hypervel\Contracts\Foundation\Application as ApplicationContract;
use Hypervel\Support\Facades\Route;
use Hypervel\Testbench\TestCase;
use Hypervel\Tests\Routing\Fixtures\Integration\CategoryBackedEnum;
use LogicException;

use function sprintf;
use function str_repeat;

class ImplicitBackedEnumRouteBindingTest extends TestCase
{
    /**
     * Define the application environment.
     */
    protected function defineEnvironment(ApplicationContract $app): void
    {
        $app->make('config')->set(['app.key' => 'AckfSECXIvnK5r28GVIWUAxmbBSjTsmF']);
    }

    public function testWithRouteCachingEnabled(): void
    {
        $this->defineCacheRoutes(<<<'PHP'
<?php

use Hypervel\Support\Facades\Route;
use Hypervel\Tests\Routing\Fixtures\Integration\CategoryBackedEnum;

Route::get('/categories/{category}', function (CategoryBackedEnum $category): string {
    return $category->value;
})->middleware('web');

Route::get('/categories-default/{category?}', function (CategoryBackedEnum $category = CategoryBackedEnum::Fruits): string {
    return $category->value;
})->middleware('web');
PHP);

        $response = $this->get('/categories/fruits');
        $response->assertSee('fruits');

        $response = $this->get('/categories/people');
        $response->assertSee('people');

        $response = $this->get('/categories/cars');
        $response->assertNotFound(404);

        $response = $this->get('/categories-default/');
        $response->assertSee('fruits');

        $response = $this->get('/categories-default/people');
        $response->assertSee('people');

        $response = $this->get('/categories-default/fruits');
        $response->assertSee('fruits');
    }

    public function testWithoutRouteCachingEnabled(): void
    {
        config(['app.key' => str_repeat('a', 32)]);

        Route::post('/categories/{category}', function (CategoryBackedEnum $category): string {
            return $category->value;
        })->middleware(['web']);

        Route::post('/categories-default/{category?}', function (CategoryBackedEnum $category = CategoryBackedEnum::Fruits): string {
            return $category->value;
        })->middleware('web');

        // REMOVED: The route that resolved an enum through Route::bind() - explicit bindings are not supported.

        $response = $this->post('/categories/fruits');
        $response->assertSee('fruits');

        $response = $this->post('/categories/people');
        $response->assertSee('people');

        $response = $this->post('/categories/cars');
        $response->assertNotFound();

        $response = $this->post('/categories-default/');
        $response->assertSee('fruits');

        $response = $this->post('/categories-default/people');
        $response->assertSee('people');

        $response = $this->post('/categories-default/fruits');
        $response->assertSee('fruits');
    }

    public function testAnEnumIsBoundByPositionWhateverTheParameterIsNamed(): void
    {
        config(['app.key' => str_repeat('a', 32)]);

        // Matched by name, this parameter would silently get its default for every URL.
        Route::get('/states/{state}', function (CategoryBackedEnum $category = CategoryBackedEnum::Fruits): string {
            return $category->value;
        })->middleware('web');

        $this->get('/states/people')->assertSee('people');
        $this->get('/states/cars')->assertNotFound();
    }

    public function testAnEnumParameterThatWasNotBoundIsRejected(): void
    {
        // Without the middleware that binds enums, the action would be handed the string.
        Route::get('/categories/{category}', fn (CategoryBackedEnum $category): string => $category->value);

        $this->withoutExceptionHandling();
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(sprintf('The action parameter typed [%s] was not given an enum.', CategoryBackedEnum::class));

        $this->get('/categories/fruits');
    }

    public function testAnEnumParameterWithADefaultThatWasNotBoundIsRejected(): void
    {
        // Without the middleware, the default must not replace the value the URL gave.
        Route::get('/states/{state}', fn (CategoryBackedEnum $category = CategoryBackedEnum::Fruits): string => $category->value);

        $this->withoutExceptionHandling();
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(sprintf('The action parameter typed [%s] was not given an enum.', CategoryBackedEnum::class));

        $this->get('/states/people');
    }

    public function testASecondParameterOfTheSameEnumWithoutARouteValueIsRejected(): void
    {
        config(['app.key' => str_repeat('a', 32)]);

        // The case bound to the first parameter must not count as the second parameter's value.
        Route::get('/categories/{from}', fn (CategoryBackedEnum $from, CategoryBackedEnum $to): string => $from->value . $to->value)
            ->middleware('web');

        $this->withoutExceptionHandling();
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(sprintf('The action parameter typed [%s] was not given an enum.', CategoryBackedEnum::class));

        $this->get('/categories/fruits');
    }
}
