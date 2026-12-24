<?php

declare(strict_types=1);

namespace Hypervel\Routing;

use BackedEnum;
use Hypervel\Routing\Exceptions\BackedEnumCaseNotFoundException;
use Hypervel\Support\Reflector;
use Hypervel\Support\StrCache;
use ReflectionNamedType;
use WeakMap;

use function array_key_exists;
use function assert;
use function is_a;
use function is_string;

/**
 * Unlike Laravel, only backed enums are bound. There is no route model binding: a controller takes the
 * route value and runs its own query, and a model-typed action parameter is rejected when the action's
 * parameters are first read (see RouteActionParameters).
 */
class ImplicitRouteBinding
{
    /**
     * Enum bindings keyed by action.
     *
     * @var array<string, array<string, class-string<BackedEnum>>>
     */
    protected static array $signatureCache = [];

    /**
     * Enum bindings keyed by callable object.
     *
     * WeakMap ensures signature metadata disappears with the callable, preventing
     * stale binding metadata from leaking to later objects that reuse an object ID.
     *
     * @var null|WeakMap<object, array<string, class-string<BackedEnum>>>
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
        $parameters = $route->parameters();

        if ($parameters === []) {
            return;
        }

        $action = $route->getAction('uses');

        if (is_string($action)) {
            $backedEnumParameters = static::$signatureCache[$action] ??= self::backedEnumParameters($route);
        } else {
            $cache = static::$objectSignatureCache ??= new WeakMap;
            $backedEnumParameters = $cache[$action] ??= self::backedEnumParameters($route);
        }

        static::resolveBackedEnumsForRoute($route, $parameters, $backedEnumParameters);
    }

    /**
     * Get the enum classes by action parameter name.
     *
     * @return array<string, class-string<BackedEnum>>
     */
    private static function backedEnumParameters(Route $route): array
    {
        $enums = [];
        foreach ($route->signatureParameters() as $parameter) {
            if (! Reflector::isParameterBackedEnumWithStringBackingType($parameter)) {
                continue;
            }

            $type = $parameter->getType();
            assert($type instanceof ReflectionNamedType);
            $class = $type->getName();
            assert(is_a($class, BackedEnum::class, true));
            $enums[$parameter->getName()] = $class;
        }

        return $enums;
    }

    /**
     * Resolve the backed enum route bindings for the route.
     *
     * @param array<string, mixed> $parameters
     * @param array<string, class-string<BackedEnum>> $backedEnumParameters
     *
     * @throws BackedEnumCaseNotFoundException
     */
    protected static function resolveBackedEnumsForRoute(Route $route, array $parameters, array $backedEnumParameters): void
    {
        foreach ($backedEnumParameters as $name => $backedEnumClass) {
            if (! $parameterName = static::getParameterName($name, $parameters)) {
                continue;
            }

            $parameterValue = $parameters[$parameterName];

            if ($parameterValue === null) {
                continue;
            }

            if (! $parameterValue instanceof $backedEnumClass) {
                $value = (string) $parameterValue;
                $parameterValue = $backedEnumClass::tryFrom($value)
                    ?? throw new BackedEnumCaseNotFoundException($backedEnumClass, $value);
            }

            $route->setParameter($parameterName, $parameterValue);
        }
    }

    /**
     * Return the parameter name if it exists in the given parameters.
     *
     * @param array<string, mixed> $parameters
     */
    protected static function getParameterName(string $name, array $parameters): ?string
    {
        if (array_key_exists($name, $parameters)) {
            return $name;
        }

        if (array_key_exists($snakedName = StrCache::snake($name), $parameters)) {
            return $snakedName;
        }

        return null;
    }
}
