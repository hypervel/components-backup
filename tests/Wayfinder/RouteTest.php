<?php

declare(strict_types=1);

namespace Hypervel\Tests\Wayfinder;

use Hypervel\Routing\Route as BaseRoute;
use Hypervel\Support\Collection;
use Hypervel\Testbench\TestCase;
use Hypervel\Wayfinder\ControllerPathResolver;
use Hypervel\Wayfinder\Parameter;
use Hypervel\Wayfinder\Route;
use Laravel\SerializableClosure\SerializableClosure;
use stdClass;
use Throwable;

use function dirname;
use function rtrim;
use function serialize;

class RouteTest extends TestCase
{
    public function testSerializedClosuresStillResolveTheirControllerPath(): void
    {
        $route = $this->routeFor(serialize(SerializableClosure::unsigned(fn () => 'ok')));

        $this->assertSame('[serialized-closure]', $route->controllerPath());
    }

    public function testSerializedClosuresAllowOnlySerializableClosureClasses(): void
    {
        $captured = new InsecureWayfinderDeserializationStub;
        $route = $this->routeFor(serialize(SerializableClosure::unsigned(function () use ($captured) {
            return $captured;
        })));

        InsecureWayfinderDeserializationStub::$instantiated = false;

        try {
            $route->controllerPath();
        } catch (Throwable) {
        }

        $this->assertFalse(InsecureWayfinderDeserializationStub::$instantiated);
    }

    public function testControllerPathsOnlyBecomeRelativeInsideTheApplicationBoundary(): void
    {
        $resolver = new ControllerPathResolver;
        $base = rtrim(base_path(), DIRECTORY_SEPARATOR);
        $inside = $base . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Http' . DIRECTORY_SEPARATOR . 'Controller.php';
        $outside = dirname($base) . DIRECTORY_SEPARATOR . 'external' . DIRECTORY_SEPARATOR . 'Controller.php';
        $sibling = $base . '-backup' . DIRECTORY_SEPARATOR . 'Controller.php';

        $this->assertSame('app/Http/Controller.php', $resolver->resolve($inside));
        $this->assertSame($outside, $resolver->resolve($outside));
        $this->assertSame($sibling, $resolver->resolve($sibling));
    }

    // REMOVED: the binding field and UrlRoutable parts of testBindingAwareDefaultsNormalizeRoutableAndEnumValues,
    // testBindingAwareDefaultsRejectPlainKeysAndUnsupportedValues and
    // testUnboundDefaultsNormalizeEnumsAndRoutableKeys - Hypervel has no route model binding, so a URL
    // default is a value keyed by the parameter name.

    public function testDefaultsNormalizeEnumValues(): void
    {
        $route = new Route(
            new BaseRoute(['GET'], 'teams/{team}', [WayfinderRouteDefaultsController::class, 'show']),
            new Collection(['team' => WayfinderRouteDefault::Team]),
            null,
        );

        $parameter = $route->parameters()->sole();

        $this->assertTrue($parameter->optional);
        $this->assertFalse($parameter->routeOptional);
        $this->assertSame('engineering', $parameter->default);
        $this->assertSame("'/teams/{team?}'", $route->uri());
    }

    public function testDefaultsIgnoreUnsupportedValues(): void
    {
        $route = new Route(
            new BaseRoute(['GET'], 'teams/{team}', [WayfinderRouteDefaultsController::class, 'show']),
            new Collection(['team' => new stdClass]),
            null,
        );

        $parameter = $route->parameters()->sole();

        $this->assertFalse($parameter->optional);
        $this->assertFalse($parameter->routeOptional);
        $this->assertNull($parameter->default);
        $this->assertSame("'/teams/{team}'", $route->uri());
    }

    public function testDefaultsNormalizeEnumsAndKeepScalars(): void
    {
        $route = new Route(
            new BaseRoute(['GET'], 'status/{status}/members/{member}', fn () => null),
            new Collection([
                'status' => WayfinderRouteDefault::Active,
                'member' => 42,
            ]),
            null,
        );

        [$status, $member] = $route->parameters()->all();

        $this->assertSame('active', $status->default);
        $this->assertSame(42, $member->default);
        $this->assertSame("'/status/{status?}/members/{member?}'", $route->uri());
    }

    public function testParameterTypesComeFromTheActionParameterOfTheSameName(): void
    {
        $route = new Route(
            new BaseRoute(['GET'], '{tenant}/posts/{post_id}/{slug}/{published}/{price}/{status}/{anything}/{unmatched}', [WayfinderRouteDefaultsController::class, 'typed']),
            new Collection,
            null,
        );

        $this->assertSame(
            ['string | number | boolean', 'number', 'string', 'boolean', 'number', '"active" | "engineering"', 'string | number | boolean', 'string | number | boolean'],
            $route->parameters()->map(fn (Parameter $parameter): string => $parameter->types)->all(),
        );
    }

    public function testOriginalNamePreservesNamespacedRouteNames(): void
    {
        $baseRoute = new BaseRoute(['GET'], 'package', fn () => null);
        $baseRoute->name('my-package::store');

        $route = new Route($baseRoute, new Collection, null);

        $this->assertSame('my-package::store', $route->originalName());
        $this->assertSame('namespaced.my-package.store', $route->name());
    }

    private function routeFor(string $serializedClosure): Route
    {
        return new Route(
            new BaseRoute(['GET'], 'foo', ['uses' => $serializedClosure]),
            new Collection,
            null,
        );
    }
}

class WayfinderRouteDefaultsController
{
    public function show(string $team): void
    {
    }

    // Middleware may remove {tenant} before the action runs, so position says nothing. A parameter the
    // container fills is never matched, whatever its name.
    public function typed(stdClass $tenant, string $slug, int $postId, bool $published, float $price, WayfinderRouteDefault $status, mixed $anything): void
    {
    }
}

enum WayfinderRouteDefault: string
{
    case Active = 'active';
    case Team = 'engineering';
}

class InsecureWayfinderDeserializationStub
{
    public static bool $instantiated = false;

    public function __wakeup(): void
    {
        self::$instantiated = true;
    }
}
