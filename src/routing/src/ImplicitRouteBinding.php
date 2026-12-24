<?php

declare(strict_types=1);

namespace Hypervel\Routing;

use BackedEnum;
use Hypervel\Container\Util;
use Hypervel\Routing\Exceptions\BackedEnumCaseNotFoundException;
use Hypervel\Support\Reflector;
use LogicException;
use ReflectionEnum;
use ReflectionParameter;
use WeakMap;

use function array_keys;
use function array_unique;
use function count;
use function is_a;
use function is_string;
use function sprintf;

/**
 * Unlike Laravel, only backed enums are bound. There is no route model binding: a controller takes the
 * route value and runs its own query, and a model-typed action parameter is rejected when the action's
 * parameters are first read (see RouteActionParameters).
 *
 * An enum parameter takes the route value in its position, as every other action parameter does, and
 * not the value of the route parameter with its name.
 */
class ImplicitRouteBinding
{
    /**
     * Enum bindings keyed by action: the enum class, and whether it is int-backed, by value position.
     *
     * @var array<string, array<int, array{class-string<BackedEnum>, bool}>>
     */
    protected static array $signatureCache = [];

    /**
     * Enum bindings keyed by callable object.
     *
     * WeakMap ensures signature metadata disappears with the callable, preventing
     * stale binding metadata from leaking to later objects that reuse an object ID.
     *
     * @var null|WeakMap<object, array<int, array{class-string<BackedEnum>, bool}>>
     */
    protected static ?WeakMap $objectSignatureCache = null;

    /**
     * Flush the static signature cache.
     *
     * Clears the process-wide signature caches shared by every coroutine;
     * next resolution re-reflects.
     */
    public static function flushCache(): void
    {
        static::$signatureCache = [];
        static::$objectSignatureCache = new WeakMap;
    }

    /**
     * Resolve the backed enum route bindings for the given route.
     *
     * @throws BackedEnumCaseNotFoundException
     */
    public static function resolveForRoute(Route $route): void
    {
        if ($route->parameters() === []) {
            return;
        }

        $action = $route->getAction('uses');

        if (is_string($action)) {
            $enums = static::$signatureCache[$action] ??= self::backedEnumParameters($route);
        } else {
            $cache = static::$objectSignatureCache ??= new WeakMap;
            $enums = $cache[$action] ??= self::backedEnumParameters($route);
        }

        if ($enums === []) {
            return;
        }

        // Middleware can remove a route parameter before this runs, so the pairing is made against
        // the parameters the route holds now, in the order the dispatcher hands them to the action.
        $parameters = $route->parametersWithoutNulls();
        $names = array_keys($parameters);

        foreach ($enums as $position => [$enum, $intBacked]) {
            // A position without a value takes the parameter's default, or the dispatcher rejects it.
            if (! isset($names[$position])) {
                continue;
            }

            $value = $parameters[$names[$position]];

            if ($value instanceof $enum) {
                continue;
            }

            $value = (string) $value;

            $route->setParameter($names[$position], match (true) {
                ! $intBacked => $enum::tryFrom($value),
                // Only the plain form of a whole number, so /posts/01 is not a second URL for /posts/1.
                $value === (string) (int) $value => $enum::tryFrom((int) $value),
                default => null,
            } ?? throw new BackedEnumCaseNotFoundException($enum, $value));
        }
    }

    /**
     * Ensure every enum parameter of the route's action can receive a route value.
     *
     * The route's parameter names and extra defaults are the most values an action can receive, since
     * middleware only removes them. An enum parameter beyond those can never be given a value.
     *
     * @throws LogicException
     */
    public static function ensureEnumsHaveValues(Route $route): void
    {
        $limit = count(array_unique([...$route->parameterNames(), ...array_keys($route->defaults)]));

        foreach (self::valueParameters($route) as $position => $parameter) {
            $enum = Reflector::getParameterClassName($parameter);

            if ($position >= $limit && $enum !== null && ! $parameter->isDefaultValueAvailable()) {
                throw new LogicException(sprintf(
                    'The action of route [%s] takes the enum [%s] as $%s, but the route has no parameter in that position. An enum parameter takes the route value in its position.',
                    $route->uri(),
                    $enum,
                    $parameter->getName(),
                ));
            }
        }
    }

    /**
     * Get the enum class, and whether it is int-backed, by the position of the route value it takes.
     *
     * @return array<int, array{class-string<BackedEnum>, bool}>
     */
    private static function backedEnumParameters(Route $route): array
    {
        $enums = [];

        foreach (self::valueParameters($route) as $position => $parameter) {
            $enum = Reflector::getParameterClassName($parameter);

            if ($enum !== null) {
                $enums[$position] = [$enum, (new ReflectionEnum($enum))->getBackingType()?->getName() === 'int'];
            }
        }

        return $enums;
    }

    /**
     * Get the action parameters that take a route value, in the order the values are delivered.
     *
     * The container fills a parameter with a contextual attribute, and one typed as a class that is
     * not a backed enum, so neither takes a position.
     *
     * @return list<ReflectionParameter>
     */
    private static function valueParameters(Route $route): array
    {
        $parameters = [];

        foreach ($route->signatureParameters() as $parameter) {
            $class = Reflector::getParameterClassName($parameter);

            if (Util::getContextualAttributeFromDependency($parameter) === null
                && ($class === null || is_a($class, BackedEnum::class, true))) {
                $parameters[] = $parameter;
            }
        }

        return $parameters;
    }
}
