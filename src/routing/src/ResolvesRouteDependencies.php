<?php

declare(strict_types=1);

namespace Hypervel\Routing;

use BackedEnum;
use Hypervel\Container\Util;
use Hypervel\Support\Reflector;
use LogicException;
use ReflectionClass;
use ReflectionParameter;
use stdClass;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

use function array_key_exists;
use function array_splice;
use function array_values;
use function is_a;
use function is_string;
use function sprintf;

trait ResolvesRouteDependencies
{
    /**
     * Whether each type-hinted class is a backed enum, keyed by class name.
     *
     * Persists for the worker lifetime — enum status never changes at runtime.
     * Bounded by the number of unique type-hinted classes in controller parameters.
     *
     * @var array<string, bool>
     */
    protected static array $enumCache = [];

    /**
     * Flush the static enum cache.
     *
     * Clears the process-wide enum lookup cache shared by every coroutine;
     * next resolution re-resolves.
     */
    public static function flushEnumCache(): void
    {
        static::$enumCache = [];
    }

    /**
     * Resolve the object method's type-hinted dependencies.
     *
     * @param array<array-key, mixed> $parameters
     * @return array<array-key, mixed>
     */
    protected function resolveClassMethodDependencies(array $parameters, object $instance, string $method): array
    {
        $action = RouteSignatureParameters::resolveActionMethod(new ReflectionClass($instance), $method);

        return $action === null ? $parameters : $this->resolveMethodDependencies($parameters, $action->getParameters());
    }

    /**
     * Resolve the given method's type-hinted dependencies.
     *
     * @param array<array-key, mixed> $parameters
     * @param array<int, ReflectionParameter> $reflectedParameters
     * @return array<array-key, mixed>
     */
    public function resolveMethodDependencies(array $parameters, array $reflectedParameters): array
    {
        return $reflectedParameters === [] ? $parameters : $this->resolveDependencies($parameters, $reflectedParameters);
    }

    /**
     * Resolve dependencies at their original positions in the action signature.
     *
     * @param array<array-key, mixed> $parameters
     * @param array<int, class-string|key-of<RouteActionParameters::SCALAR_TYPES>|ReflectionParameter> $dependencies
     * @return array<array-key, mixed>
     *
     * @throws LogicException
     * @throws NotFoundHttpException
     */
    private function resolveDependencies(array $parameters, array $dependencies): array
    {
        $instanceCount = 0;
        // Defaults use the original route values, before injected dependencies shift their positions.
        $originalParameters = $parameters;

        foreach ($dependencies as $key => $parameter) {
            if (is_string($parameter)) {
                if (isset(RouteActionParameters::SCALAR_TYPES[$parameter])) {
                    $values ??= array_values($originalParameters);
                    $this->ensureScalarForm($parameter, $values[$key - $instanceCount] ?? null);

                    continue;
                }

                /** @var class-string $parameter */
                if ($this->isBackedEnum($parameter)) {
                    $values ??= array_values($originalParameters);
                    $this->ensureEnum($parameter, $values[$key - $instanceCount] ?? null);
                } elseif (! $this->alreadyInParameters($parameter, $parameters)) {
                    ++$instanceCount;
                    $this->spliceIntoParameters($parameters, $key, $this->resolveClassParameter($parameter));
                }

                continue;
            }

            $values ??= array_values($originalParameters);
            $skippableValue ??= new stdClass;
            $instance = $this->transformDependency($parameter, $parameters, $skippableValue);

            if ($instance !== $skippableValue) {
                ++$instanceCount;

                $this->spliceIntoParameters($parameters, $key, $instance);
            } elseif (! isset($values[$key - $instanceCount]) && $parameter->isDefaultValueAvailable()) {
                $instance = $parameter->getDefaultValue();
                $this->spliceIntoParameters($parameters, $key, $instance);
            } elseif (array_key_exists($key - $instanceCount, $values)) {
                $instance = $values[$key - $instanceCount];

                if (($type = RouteActionParameters::scalarType($parameter)) !== null) {
                    $this->ensureScalarForm($type, $instance);
                } elseif (($class = Reflector::getParameterClassName($parameter)) !== null && $this->isBackedEnum($class)) {
                    $this->ensureEnum($class, $instance);
                }
            } else {
                continue;
            }

            if (($attributes = $parameter->getAttributes()) !== []) {
                // @phpstan-ignore method.nonObject (the router gives a route its container before it is dispatched)
                $this->container->fireAfterResolvingAttributeCallbacks($attributes, $instance);
            }
        }

        return $parameters;
    }

    /**
     * Ensure a route value given to an int, float or bool parameter is the plain spelling of that type.
     *
     * Without this PHP would throw a TypeError for a URL such as /posts/abc, which is a 500, and would
     * read any text as true for a bool.
     *
     * @param key-of<RouteActionParameters::SCALAR_TYPES> $type
     *
     * @throws NotFoundHttpException
     */
    private function ensureScalarForm(string $type, mixed $value): void
    {
        if (is_string($value) && RouteActionParameters::scalarValue($type, $value) === null) {
            throw new NotFoundHttpException;
        }
    }

    /**
     * Ensure a backed enum parameter was given one of its cases.
     *
     * An enum takes the route value in its position, as an int or a string parameter does. Looking for
     * a case anywhere among the parameters would let a second parameter of the same enum go unfilled,
     * and would hand a parameter with a default that default whatever the URL says.
     *
     * @param class-string $enum
     *
     * @throws LogicException
     */
    private function ensureEnum(string $enum, mixed $value): void
    {
        if (! $value instanceof $enum) {
            throw new LogicException(sprintf(
                'The action parameter typed [%s] was not given an enum. A backed enum takes the route value in its position, which the SubstituteBindings middleware converts.',
                $enum,
            ));
        }
    }

    /**
     * Determine whether the class is a backed enum, which takes a route value and is never built.
     */
    private function isBackedEnum(string $className): bool
    {
        return static::$enumCache[$className] ??= is_a($className, BackedEnum::class, true);
    }

    /**
     * Attempt to transform the given parameter into a class instance.
     *
     * @param array<array-key, mixed> $parameters
     */
    protected function transformDependency(ReflectionParameter $parameter, array $parameters, object $skippableValue): mixed
    {
        if ($attribute = Util::getContextualAttributeFromDependency($parameter)) {
            // @phpstan-ignore method.nonObject (the router gives a route its container before it is dispatched)
            return $this->container->resolveFromAttribute($attribute, $parameter);
        }

        $className = Reflector::getParameterClassName($parameter);

        // If the parameter has a type-hinted class, we will check to see if it is already in
        // the list of parameters. If it is we will just skip it, as an object a middleware set
        // on the route takes that position; otherwise, we resolve it here. A backed enum is a
        // route value, so it is skipped too.
        if ($className && ! $this->isBackedEnum($className) && ! $this->alreadyInParameters($className, $parameters)) {
            return $this->resolveClassParameter($className, $parameter);
        }

        return $skippableValue;
    }

    /**
     * Resolve a class dependency, or its default when it declares one.
     *
     * @param class-string $className
     */
    private function resolveClassParameter(string $className, ?ReflectionParameter $parameter = null): mixed
    {
        return $parameter?->isDefaultValueAvailable()
            ? $parameter->getDefaultValue()
            // @phpstan-ignore method.nonObject (the router gives a route its container before it is dispatched)
            : $this->container->make($className);
    }

    /**
     * Determine if an object of the given class is in a list of parameters.
     *
     * @param array<array-key, mixed> $parameters
     */
    protected function alreadyInParameters(string $class, array $parameters): bool
    {
        foreach ($parameters as $value) {
            if ($value instanceof $class) {
                return true;
            }
        }

        return false;
    }

    /**
     * Splice the given value into the parameter list.
     *
     * @param array<array-key, mixed> $parameters
     */
    protected function spliceIntoParameters(array &$parameters, int $offset, mixed $value): void
    {
        array_splice(
            $parameters,
            $offset,
            0,
            [$value]
        );
    }
}
