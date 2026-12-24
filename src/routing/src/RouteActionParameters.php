<?php

declare(strict_types=1);

namespace Hypervel\Routing;

use Hypervel\Container\Util;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Support\Reflector;
use LogicException;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;

use function is_a;
use function sprintf;

/**
 * @internal
 */
final readonly class RouteActionParameters
{
    /**
     * Marks a plain int parameter, whose route value is checked to be a whole number.
     */
    public const string INTEGER = 'int';

    /** @var array<int, class-string|ReflectionParameter|self::INTEGER> */
    public array $dependencies;

    /**
     * Keep the full signature for custom dispatchers and only the positions that need work for standard dispatch.
     *
     * @param array<int, ReflectionParameter> $parameters
     *
     * @throws LogicException
     */
    public function __construct(public array $parameters)
    {
        $dependencies = [];

        foreach ($parameters as $index => $parameter) {
            $class = Reflector::getParameterClassName($parameter);

            // There is no route model binding, and without this the container would build an empty model.
            if ($class !== null && is_a($class, Model::class, true) && Util::getContextualAttributeFromDependency($parameter) === null) {
                $function = $parameter->getDeclaringFunction();

                throw new LogicException(self::modelParameterMessage(match (true) {
                    // A closure written inside a class method is reported as a method of that class.
                    $function->isClosure() => 'a route closure',
                    $function instanceof ReflectionMethod => $function->class . '::' . $function->getName() . '()',
                    default => $function->getName() . '()',
                }, $class, $parameter->getName()));
            }

            // Resolving an attribute or reading a default can run application code during warmup.
            if ($parameter->isDefaultValueAvailable() || $parameter->getAttributes() !== []) {
                $dependencies[$index] = $parameter;
            } elseif ($class !== null) {
                $dependencies[$index] = $class;
            } elseif (self::isInteger($parameter)) {
                $dependencies[$index] = self::INTEGER;
            }
        }

        $this->dependencies = $dependencies;
    }

    /**
     * Determine whether the parameter is declared as int or ?int and nothing else.
     */
    public static function isInteger(ReflectionParameter $parameter): bool
    {
        $type = $parameter->getType();

        return $type instanceof ReflectionNamedType && $type->getName() === 'int';
    }

    /**
     * Get the error for an action parameter typed as a model.
     *
     * The analyzer reports the same text, so the action is given as it should read in the message.
     *
     * @param class-string<Model> $class
     */
    public static function modelParameterMessage(string $action, string $class, string $parameter): string
    {
        return sprintf(
            'Route model binding is not supported, so [%s] cannot take the model [%s] as $%s. Take the route value and query for the model, as in %s::query()->find($id) ?? abort(404).',
            $action,
            $class,
            $parameter,
            class_basename($class),
        );
    }
}
