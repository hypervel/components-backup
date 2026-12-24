<?php

declare(strict_types=1);

namespace Hypervel\Routing;

use Hypervel\Container\Util;
use Hypervel\Support\Reflector;
use ReflectionClass;
use ReflectionParameter;
use stdClass;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

use function array_key_exists;
use function array_splice;
use function array_values;
use function is_string;

trait ResolvesRouteDependencies
{
    /**
     * Cached isEnum results keyed by class name.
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
     * @param array<int, class-string|ReflectionParameter|RouteActionParameters::INTEGER> $dependencies
     * @return array<array-key, mixed>
     *
     * @throws NotFoundHttpException
     */
    private function resolveDependencies(array $parameters, array $dependencies): array
    {
        $instanceCount = 0;
        // Defaults use the original route values, before injected dependencies shift their positions.
        $originalParameters = $parameters;

        foreach ($dependencies as $key => $parameter) {
            if ($parameter === RouteActionParameters::INTEGER) {
                $values ??= array_values($originalParameters);
                $this->ensureWholeNumber($values[$key - $instanceCount] ?? null);

                continue;
            }

            if (is_string($parameter)) {
                if (! $this->alreadyInParameters($parameter, $parameters)) {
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

                if (RouteActionParameters::isInteger($parameter)) {
                    $this->ensureWholeNumber($instance);
                }
            } else {
                continue;
            }

            if (($attributes = $parameter->getAttributes()) !== []) {
                $this->container->fireAfterResolvingAttributeCallbacks($attributes, $instance);
            }
        }

        return $parameters;
    }

    /**
     * Ensure a route value given to an int parameter is a whole number that fits in an int.
     *
     * Without this PHP would throw a TypeError for a URL such as /posts/abc, which is a 500. Only the
     * plain spelling passes, so /posts/01 and /posts/+1 are not second URLs for /posts/1.
     *
     * @throws NotFoundHttpException
     */
    private function ensureWholeNumber(mixed $value): void
    {
        if (is_string($value) && $value !== (string) (int) $value) {
            throw new NotFoundHttpException;
        }
    }

    /**
     * Attempt to transform the given parameter into a class instance.
     *
     * @param array<array-key, mixed> $parameters
     */
    protected function transformDependency(ReflectionParameter $parameter, array $parameters, object $skippableValue): mixed
    {
        if ($attribute = Util::getContextualAttributeFromDependency($parameter)) {
            return $this->container->resolveFromAttribute($attribute, $parameter);
        }

        $className = Reflector::getParameterClassName($parameter);

        // If the parameter has a type-hinted class, we will check to see if it is already in
        // the list of parameters. If it is we will just skip it, as a bound enum or an object
        // a middleware set on the route takes that position; otherwise, we resolve it here.
        if ($className && ! $this->alreadyInParameters($className, $parameters)) {
            return $this->resolveClassParameter($className, $parameter);
        }

        return $skippableValue;
    }

    /**
     * Resolve a class dependency or its optional enum default.
     */
    private function resolveClassParameter(string $className, ?ReflectionParameter $parameter = null): mixed
    {
        $isEnum = static::$enumCache[$className] ??= (new ReflectionClass($className))->isEnum();

        return $parameter?->isDefaultValueAvailable()
            ? ($isEnum ? $parameter->getDefaultValue() : null)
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
