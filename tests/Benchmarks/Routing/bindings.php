#!/usr/bin/env php
<?php

declare(strict_types=1);

namespace Hypervel\Tests\Benchmarks\Routing;

use Hypervel\Container\Container;
use Hypervel\Events\Dispatcher;
use Hypervel\Http\Request;
use Hypervel\Routing\ImplicitRouteBinding;
use Hypervel\Routing\Router;
use Hypervel\Tests\Benchmarks\MicroBenchmark;
use RuntimeException;

use function array_last;
use function dirname;

require dirname(__DIR__, 3) . '/tests/bootstrap.php';

enum Section: string
{
    case News = 'news';
}

$container = new Container;
$request = Request::create('/entries/42');
$scenarios = [];

foreach ([
    'empty' => ['entries', static fn (): null => null, [], null],
    'scalar' => ['entries/{id}', static fn (int $id): int => $id, ['id' => '42'], '42'],
    'enum' => ['sections/{section}', static fn (Section $section): Section => $section, ['section' => 'news'], Section::News],
    'cold' => ['sections/{section}', static fn (Section $section): Section => $section, ['section' => 'news'], Section::News],
] as $name => [$uri, $action, $parameters, $expected]) {
    $router = new Router(new Dispatcher($container), $container);
    $route = $router->get($uri, $action);

    $scenarios[$name] = static function (int $operations) use ($name, $request, $router, $route, $parameters): void {
        for ($index = 0; $index < $operations; ++$index) {
            if ($name === 'cold') {
                ImplicitRouteBinding::flushCache();
            }

            $route->bindFromCompiledMatch($parameters, $request);
            $router->substituteImplicitBindings($route);
        }
    };

    $scenarios[$name](1);
    $value = array_last($route->parameters());
    if ($value !== $expected) {
        throw new RuntimeException("Unexpected binding for [{$name}].");
    }
}

MicroBenchmark::run($scenarios);
