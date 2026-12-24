<?php

declare(strict_types=1);

namespace Hypervel\Tests\Routing\ImplicitRouteBindingTest;

use Closure;
use Hypervel\Http\Request;
use Hypervel\Routing\Exceptions\BackedEnumCaseNotFoundException;
use Hypervel\Routing\ImplicitRouteBinding;
use Hypervel\Routing\Route;
use Hypervel\Tests\Routing\Fixtures\CategoryBackedEnum;
use Hypervel\Tests\Routing\Fixtures\CategoryEnum;
use Hypervel\Tests\TestCase;
use ReflectionProperty;
use WeakMap;

class ImplicitRouteBindingTest extends TestCase
{
    public function testItDoesNotInspectTheActionWhenTheRouteHasNoParameters(): void
    {
        $route = new EmptyParameterRoute('GET', '/test', fn () => 'ok');
        $route->bind(Request::create('/test'));

        ImplicitRouteBinding::resolveForRoute($route);

        $this->assertSame(0, $route->signatureParameterCalls);
    }

    public function testItCanResolveTheImplicitBackedEnumRouteBindingsForTheGivenRoute(): void
    {
        $action = ['uses' => function (CategoryBackedEnum $category) {
            return $category->value;
        }];

        $route = new Route('GET', '/test/{category}', $action);
        $route->bind(Request::create('/test/fruits'));

        $route->prepareForSerialization();

        ImplicitRouteBinding::resolveForRoute($route);

        $this->assertSame('fruits', $route->parameter('category')->value);
    }

    public function testItCanResolveTheImplicitBackedEnumRouteBindingsForTheGivenRouteWithOptionalParameter(): void
    {
        $action = ['uses' => function (?CategoryBackedEnum $category = null) {
            return $category->value;
        }];

        $route = new Route('GET', '/test/{category?}', $action);
        $route->bind(Request::create('/test/fruits'));

        $route->prepareForSerialization();

        ImplicitRouteBinding::resolveForRoute($route);

        $this->assertSame('fruits', $route->parameter('category')->value);
    }

    public function testItHandlesOptionalImplicitBackedEnumRouteBindingsForTheGivenRouteWithOptionalParameter(): void
    {
        $action = ['uses' => function (?CategoryBackedEnum $category = null) {
            return $category->value;
        }];

        $route = (new Route('GET', '/test/{category?}', $action))->defaults('category', null);
        $route->bind(Request::create('/test'));

        $route->prepareForSerialization();

        ImplicitRouteBinding::resolveForRoute($route);

        $this->assertNull($route->parameter('category'));
    }

    public function testItDoesNotResolveImplicitNonBackedEnumRouteBindingsForTheGivenRoute(): void
    {
        $action = ['uses' => function (CategoryEnum $category) {
            return $category->value;
        }];

        $route = new Route('GET', '/test/{category}', $action);
        $route->bind(Request::create('/test/fruits'));

        $route->prepareForSerialization();

        ImplicitRouteBinding::resolveForRoute($route);

        $this->assertIsString($route->parameter('category'));
        $this->assertSame('fruits', $route->parameter('category'));
    }

    public function testImplicitBackedEnumInternalException(): void
    {
        $action = ['uses' => function (CategoryBackedEnum $category): string {
            return $category->value;
        }];

        $route = new Route('GET', '/test/{category}', $action);
        $route->bind(Request::create('/test/cars'));

        $route->prepareForSerialization();

        $this->expectExceptionObject(new BackedEnumCaseNotFoundException(CategoryBackedEnum::class, 'cars'));

        ImplicitRouteBinding::resolveForRoute($route);
    }

    public function testInvalidEnumDefaultReportsTheAttemptedValue(): void
    {
        $route = (new Route('GET', 'test/{category?}', static fn (CategoryBackedEnum $category) => $category))
            ->defaults('category', 7)
            ->bind(Request::create('/test'));

        $this->expectExceptionObject(new BackedEnumCaseNotFoundException(CategoryBackedEnum::class, '7'));

        ImplicitRouteBinding::resolveForRoute($route);
    }

    // REMOVED: testItCanResolveTheImplicitModelRouteBindingsForTheGivenRoute,
    // testItResolvesTrashedBindingsForNonModelBindings, testItResolvesScopedTrashedBindingsThroughNonModelParents,
    // testMissingNullBindingsReportNoIdentifiers and testItUsesAFreshModelForEachImplicitRouteBinding - Hypervel
    // has no route model binding. Only backed enums are bound.

    public function testItResolvesInvokableObjectSignatureParameters(): void
    {
        $route = new Route(
            'GET',
            '/test/{category}',
            ['uses' => new ImplicitRouteBindingInvoker],
        );
        $route->bind(Request::create('/test/fruits'));

        ImplicitRouteBinding::resolveForRoute($route);

        $this->assertInstanceOf(CategoryBackedEnum::class, $route->parameter('category'));
        $this->assertSame('fruits', $route->parameter('category')->value);
    }

    public function testItDoesNotReuseStaleImplicitBindingSignatureParametersWhenClosureObjectIdIsReused(): void
    {
        $closureWithNoParameters = function () {
            return 'ok';
        };
        $closureWithEnumParameter = function (CategoryBackedEnum $category) {
            return $category->value;
        };

        $this->seedImplicitBindingSignatureCache($closureWithNoParameters, []);

        $route = new Route('GET', '/test/{category}', ['uses' => $closureWithEnumParameter]);
        $route->bind(Request::create('/test/fruits'));

        ImplicitRouteBinding::resolveForRoute($route);

        $this->assertInstanceOf(CategoryBackedEnum::class, $route->parameter('category'));
        $this->assertSame('fruits', $route->parameter('category')->value);

        $reflectionProperty = new ReflectionProperty(ImplicitRouteBinding::class, 'objectSignatureCache');
        $cache = $reflectionProperty->getValue();

        $this->assertInstanceOf(WeakMap::class, $cache);
        $this->assertCount(2, $cache);
        $this->assertSame([], $cache[$closureWithNoParameters]);
        $this->assertSame(['category' => CategoryBackedEnum::class], $cache[$closureWithEnumParameter]);
    }

    protected function seedImplicitBindingSignatureCache(
        Closure $staleClosure,
        array $signature,
    ): void {
        $reflectionProperty = new ReflectionProperty(ImplicitRouteBinding::class, 'objectSignatureCache');
        $cache = $reflectionProperty->getValue();

        if (! $cache instanceof WeakMap) {
            $cache = new WeakMap;
        }

        $cache[$staleClosure] = $signature;
        $reflectionProperty->setValue(null, $cache);
    }
}

class EmptyParameterRoute extends Route
{
    public int $signatureParameterCalls = 0;

    public function signatureParameters(): array
    {
        ++$this->signatureParameterCalls;

        return parent::signatureParameters();
    }
}

class ImplicitRouteBindingInvoker
{
    public function __invoke(CategoryBackedEnum $category): string
    {
        return $category->value;
    }
}
