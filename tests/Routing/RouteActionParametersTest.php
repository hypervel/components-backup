<?php

declare(strict_types=1);

namespace Hypervel\Tests\Routing;

use Hypervel\Database\Eloquent\Model;
use Hypervel\Support\Facades\Route;
use Hypervel\Testbench\TestCase;
use LogicException;
use PHPUnit\Framework\Attributes\TestWith;

use function sprintf;

class RouteActionParametersTest extends TestCase
{
    public function testTypedParametersReceiveConvertedRouteValues(): void
    {
        $this->defineTypedRoutes();

        $this->getJson('/closure/12')->assertOk()->assertExactJson(['id' => 12]);
        $this->getJson('/controller/12')->assertOk()->assertExactJson(['id' => 12]);
        $this->getJson('/page')->assertOk()->assertExactJson(['page' => 1]);
        $this->getJson('/page/2')->assertOk()->assertExactJson(['page' => 2]);

        $this->getJson('/price/12.50')->assertOk()->assertExactJson(['price' => 12.5]);
        $this->getJson('/price/-3')->assertOk()->assertExactJson(['price' => -3]);
        $this->getJson('/rate')->assertOk()->assertExactJson(['rate' => null]);

        $this->getJson('/active/1')->assertOk()->assertExactJson(['active' => true]);
        $this->getJson('/active/0')->assertOk()->assertExactJson(['active' => false]);
    }

    #[TestWith(['abc'])]
    #[TestWith(['01'])]
    #[TestWith(['+1'])]
    #[TestWith(['1.5'])]
    #[TestWith(['9223372036854775808'])]
    public function testARouteValueThatIsNotAWholeNumberIsNotFoundForAnIntParameter(string $value): void
    {
        $this->defineTypedRoutes();

        $this->getJson("/closure/{$value}")->assertNotFound();
        $this->getJson("/controller/{$value}")->assertNotFound();
        $this->getJson("/page/{$value}")->assertNotFound();
    }

    #[TestWith(['abc'])]
    #[TestWith(['01.5'])]
    #[TestWith(['+1.5'])]
    #[TestWith(['1.'])]
    #[TestWith(['.5'])]
    #[TestWith(['1e3'])]
    public function testARouteValueThatIsNotAPlainNumberIsNotFoundForAFloatParameter(string $value): void
    {
        $this->defineTypedRoutes();

        $this->getJson("/price/{$value}")->assertNotFound();
        $this->getJson("/rate/{$value}")->assertNotFound();
    }

    #[TestWith(['true'])]
    #[TestWith(['false'])]
    #[TestWith(['yes'])]
    #[TestWith(['2'])]
    #[TestWith(['01'])]
    public function testARouteValueThatIsNotOneOrZeroIsNotFoundForABoolParameter(string $value): void
    {
        $this->defineTypedRoutes();

        $this->getJson("/active/{$value}")->assertNotFound();
    }

    public function testAModelTypedClosureParameterIsRejected(): void
    {
        Route::get('/user/{user}', fn (RouteActionParametersUser $user) => $user); // @phpstan-ignore hypervel.routeModelParameter (The test checks that the action is rejected.)

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(sprintf(
            'Route model binding is not supported, so [a route closure] cannot take the model [%s] as $user. Take the route value and query for the model, as in RouteActionParametersUser::query()->find($id) ?? abort(404).',
            RouteActionParametersUser::class,
        ));

        $this->withoutExceptionHandling()->get('/user/1');
    }

    public function testAModelTypedControllerParameterIsRejected(): void
    {
        Route::get('/user/{user}', [RouteActionParametersController::class, 'bound']); // @phpstan-ignore hypervel.routeModelParameter (The test checks that the action is rejected.)

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(sprintf(
            'Route model binding is not supported, so [%s::bound()] cannot take the model [%s] as $user.',
            RouteActionParametersController::class,
            RouteActionParametersUser::class,
        ));

        $this->withoutExceptionHandling()->get('/user/1');
    }

    /**
     * Define a route for each parameter type a route value is converted to.
     */
    private function defineTypedRoutes(): void
    {
        Route::get('/closure/{id}', fn (int $id) => ['id' => $id]);
        Route::get('/controller/{id}', [RouteActionParametersController::class, 'show']);
        Route::get('/page/{page?}', fn (int $page = 1) => ['page' => $page]);
        Route::get('/price/{price}', fn (float $price) => ['price' => $price]);
        Route::get('/rate/{rate?}', fn (?float $rate = null) => ['rate' => $rate]);
        Route::get('/active/{active}', fn (bool $active) => ['active' => $active]);
    }
}

class RouteActionParametersController
{
    /**
     * Return the route value the action received.
     *
     * @return array{id: int}
     */
    public function show(int $id): array
    {
        return ['id' => $id];
    }

    /**
     * Take a model where a route value is expected.
     */
    public function bound(RouteActionParametersUser $user): RouteActionParametersUser
    {
        return $user;
    }
}

class RouteActionParametersUser extends Model
{
}
