<?php

declare(strict_types=1);

namespace Hypervel\Routing;

use BackedEnum;
use Hypervel\Container\Util;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Support\Reflector;
use LogicException;
use ReflectionEnum;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;

use function is_a;
use function is_finite;
use function preg_match;
use function sprintf;

/**
 * @internal
 */
final readonly class RouteActionParameters
{
    /**
     * The scalar types a route value is checked against. A dependency holding one of these names marks
     * a parameter declared as that type and nothing else.
     */
    public const array SCALAR_TYPES = ['int' => true, 'float' => true, 'bool' => true];

    /** @var array<int, class-string|key-of<self::SCALAR_TYPES>|ReflectionParameter> */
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
            } elseif (($type = self::scalarType($parameter)) !== null) {
                $dependencies[$index] = $type;
            }
        }

        $this->dependencies = $dependencies;
    }

    /**
     * Get the scalar type the parameter declares, alone or nullable: int, float or bool.
     *
     * @return null|key-of<self::SCALAR_TYPES>
     */
    public static function scalarType(ReflectionParameter $parameter): ?string
    {
        $type = $parameter->getType();

        return $type instanceof ReflectionNamedType && isset(self::SCALAR_TYPES[$name = $type->getName()]) ? $name : null;
    }

    /**
     * Convert a route or channel value to the scalar type its parameter declares.
     *
     * Returns null unless the value is the one plain spelling of that type, so /posts/01 and /posts/+1
     * are not second URLs for /posts/1. A bool is 1 or 0, the form URL generation writes.
     *
     * @param key-of<self::SCALAR_TYPES> $type
     */
    public static function scalarValue(string $type, string $value): bool|float|int|null
    {
        return match ($type) {
            'int' => $value === (string) ($integer = (int) $value) ? $integer : null,
            'float' => preg_match('/^-?(?:0|[1-9]\d*)(?:\.\d+)?$/', $value) === 1 && is_finite($float = (float) $value) ? $float : null,
            'bool' => match ($value) {
                '1' => true,
                '0' => false,
                default => null,
            },
        };
    }

    /**
     * Determine if a backed enum is backed by an int.
     *
     * @param class-string<BackedEnum> $enum
     */
    public static function enumIsIntBacked(string $enum): bool
    {
        return (new ReflectionEnum($enum))->getBackingType()?->getName() === 'int';
    }

    /**
     * Convert a route or channel value to a case of the backed enum its parameter declares.
     *
     * Returns null when the value is not a case. An int-backed enum takes only the plain form of a
     * whole number, so /posts/01 is not a second URL for /posts/1.
     *
     * @template TEnum of BackedEnum
     *
     * @param class-string<TEnum> $enum
     * @return null|TEnum
     */
    public static function enumValue(string $enum, bool $intBacked, string $value): ?BackedEnum
    {
        return match (true) {
            ! $intBacked => $enum::tryFrom($value),
            $value === (string) (int) $value => $enum::tryFrom((int) $value),
            default => null,
        };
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
