<?php

declare(strict_types=1);

namespace Hypervel\Tests\PHPStan\Rules;

use Hypervel\PHPStan\Rules\RouteModelParameterRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

use function sprintf;

/** @extends RuleTestCase<RouteModelParameterRule> */
class RouteModelParameterRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return self::getContainer()->getByType(RouteModelParameterRule::class);
    }

    public function testRule(): void
    {
        $route = static fn (string $action): string => sprintf(
            'Route model binding is not supported, so [%s] cannot take the model [App\Post] as $post. Take the route value and query for the model, as in Post::query()->find($id) ?? abort(404).',
            $action,
        );
        $channel = 'Route model binding is not supported, so the channel [posts.{post}] cannot take the model [App\Post] as $post. Take the channel value and query for the model in the callback.';

        $this->analyse([__DIR__ . '/data/route-model-parameters.php'], [
            [$route('a route closure'), 68],
            [$route('a route closure'), 70],
            [$route('RouteModelParameters\PostController::show()'), 71],
            [$route('RouteModelParameters\PostController::update()'), 72],
            [$route('RouteModelParameters\ShowPost::__invoke()'), 73],
            [$route('RouteModelParameters\PostController::show()'), 74],
            [$route('a route closure'), 75],
            [$route('RouteModelParameters\PostController::show()'), 77],
            [$route('RouteModelParameters\PostController::show()'), 78],
            [$route('RouteModelParameters\PostController::show()'), 79],
            [$route('RouteModelParameters\PostController::show()'), 80],
            [$route('RouteModelParameters\PostController::update()'), 80],
            [$route('RouteModelParameters\PostController::show()'), 81],
            [$route('RouteModelParameters\PostController::update()'), 81],
            [$channel, 83],
            [$channel, 86],
            [$channel, 87],
            [$channel, 89],
        ]);
    }

    public static function getAdditionalConfigFiles(): array
    {
        return [__DIR__ . '/../phpstan-tests.neon'];
    }
}
