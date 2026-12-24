<?php

declare(strict_types=1);

namespace Hypervel\PHPStan\ClosureTypes;

use Hypervel\Database\Eloquent\Builder;
use Hypervel\Database\Eloquent\Relations\BelongsToMany;
use Hypervel\Database\Eloquent\Relations\HasOneOrManyThrough;
use Hypervel\Database\Query\Builder as QueryBuilder;
use Hypervel\PHPStan\Reflection\ForwardedMethodReflection;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PHPStan\Analyser\Scope;
use PHPStan\DependencyInjection\AutowiredService;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ParameterReflection;
use PHPStan\Type\ClosureType;
use PHPStan\Type\MethodParameterClosureTypeExtension;
use PHPStan\Type\NeverType;
use PHPStan\Type\NullType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StaticMethodParameterClosureTypeExtension;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\TypeTraverser;
use PHPStan\Type\TypeUtils;

use function in_array;
use function strtolower;

/**
 * Narrow Eloquent query callback builder types on short-form where helpers.
 *
 * Stub conditional types cannot tell an omitted operator from an explicit null in two-argument
 * short-form calls, so those stubs keep both builders open when operator and value are null and this
 * extension resolves the exact builder from the call arguments.
 */
#[AutowiredService]
class EloquentQueryCallbackExtension implements MethodParameterClosureTypeExtension, StaticMethodParameterClosureTypeExtension
{
    /**
     * Short-form where methods mapped to the classes that declare them. The column is their first parameter.
     *
     * @var array<string, list<class-string>>
     */
    private const array SHORT_FORM_METHODS = [
        'orwhere' => [Builder::class],
        'wherenot' => [Builder::class],
        'orwherenot' => [Builder::class],
        'firstwhere' => [BelongsToMany::class, HasOneOrManyThrough::class],
    ];

    /**
     * Determine whether the parameter is a supported short-form Eloquent where callback.
     */
    public function isMethodSupported(MethodReflection $methodReflection, ParameterReflection $parameter): bool
    {
        return $parameter->getName() === 'column'
            && $this->isShortFormMethod($methodReflection);
    }

    /**
     * Determine whether the parameter is a supported short-form Eloquent where callback.
     */
    public function isStaticMethodSupported(MethodReflection $methodReflection, ParameterReflection $parameter): bool
    {
        return $this->isMethodSupported($methodReflection, $parameter);
    }

    /**
     * Return the callback type for an instance call.
     */
    public function getTypeFromMethodCall(MethodReflection $methodReflection, MethodCall $methodCall, ParameterReflection $parameter, Scope $scope): ?Type
    {
        return $this->resolveCallbackExpectation($methodReflection, $methodCall, $parameter, $scope)['parameterType'] ?? null;
    }

    /**
     * Return the callback type for a static call.
     */
    public function getTypeFromStaticMethodCall(MethodReflection $methodReflection, StaticCall $methodCall, ParameterReflection $parameter, Scope $scope): ?Type
    {
        return $this->resolveCallbackExpectation($methodReflection, $methodCall, $parameter, $scope)['parameterType'] ?? null;
    }

    /**
     * Determine whether a method name is that of a short-form where helper.
     */
    public function isShortFormMethodName(string $methodName): bool
    {
        return isset(self::SHORT_FORM_METHODS[strtolower($methodName)]);
    }

    /**
     * Determine whether the resolved method is a framework short-form where helper.
     */
    public function isShortFormMethod(MethodReflection $methodReflection): bool
    {
        $owners = self::SHORT_FORM_METHODS[strtolower($methodReflection->getName())] ?? [];

        return in_array($this->unwrapForwardedMethod($methodReflection)->getDeclaringClass()->getName(), $owners, true);
    }

    /**
     * Resolve the narrowed parameter type, call mode, and expected callback builder type for this call.
     *
     * @return null|array{parameterType: Type, mode: 'both'|'eloquent'|'subquery', builderType: Type}
     */
    public function resolveCallbackExpectation(MethodReflection $methodReflection, MethodCall|StaticCall $call, ParameterReflection $parameter, Scope $scope): ?array
    {
        if (! $this->isShortFormMethodName($methodReflection->getName())) {
            return null;
        }

        $arguments = [];

        foreach ($call->getArgs() as $position => $argument) {
            // An unpacked argument hides argument count and positional targets.
            if ($argument->unpack) {
                return null;
            }

            $arguments[$argument->name?->toString() ?? $position] = $argument->value;
        }

        $mode = $this->shortFormMode($arguments, $scope);
        $parameterType = TypeUtils::resolveLateResolvableTypes($parameter->getType());
        $queryBuilderType = new ObjectType(QueryBuilder::class);
        $builderSuperType = TypeCombinator::union(
            new ObjectType(Builder::class),
            $queryBuilderType,
        );
        $resolvedBuilderType = null;

        $narrowedType = TypeTraverser::map($parameterType, static function (Type $type, callable $traverse) use ($builderSuperType, $queryBuilderType, $mode, &$resolvedBuilderType): Type {
            if (! $type instanceof ClosureType) {
                return $traverse($type);
            }

            return $type->traverse(static function (Type $innerType) use ($builderSuperType, $queryBuilderType, $mode, &$resolvedBuilderType): Type {
                if (! $builderSuperType->isSuperTypeOf($innerType)->yes()) {
                    return $innerType;
                }

                if ($mode === 'subquery') {
                    return $resolvedBuilderType = $queryBuilderType;
                }

                $eloquentType = TypeUtils::toStrictUnion(TypeCombinator::remove($innerType, $queryBuilderType));

                if ($eloquentType instanceof NeverType) {
                    return $innerType;
                }

                return $resolvedBuilderType = $mode === 'both'
                    ? TypeCombinator::union($eloquentType, $queryBuilderType)
                    : $eloquentType;
            });
        });

        if ($resolvedBuilderType === null) {
            return null;
        }

        return [
            'parameterType' => $narrowedType,
            'mode' => $mode,
            'builderType' => $resolvedBuilderType,
        ];
    }

    /**
     * Unwrap forwarded calls to the underlying method without jumping to a native override's parent prototype.
     */
    private function unwrapForwardedMethod(MethodReflection $method): MethodReflection
    {
        while (($prototype = $method->getPrototype()) instanceof ForwardedMethodReflection) {
            $method = $prototype->getForwardedMethod();
        }

        return $method;
    }

    /**
     * Determine whether a short-form where call invokes an Eloquent callback, a subquery callback, or either.
     *
     * @param array<int|string, Expr> $arguments
     * @return 'both'|'eloquent'|'subquery'
     */
    private function shortFormMode(array $arguments, Scope $scope): string
    {
        $operatorArgument = $arguments['operator'] ?? $arguments[1] ?? null;
        $valueArgument = $arguments['value'] ?? $arguments[2] ?? null;
        $hasLaterArgument = $valueArgument !== null
            || isset($arguments['boolean'])
            || isset($arguments[3]);

        // A two-argument call rewrites [$value, $operator] = [$operator, '='], so the callback always receives QueryBuilder.
        if ($operatorArgument !== null && ! $hasLaterArgument) {
            return 'subquery';
        }

        $operatorType = $operatorArgument !== null ? $scope->getType($operatorArgument) : new NullType;
        $valueType = $valueArgument !== null ? $scope->getType($valueArgument) : new NullType;

        if ($operatorType->isNull()->no() || $valueType->isNull()->no()) {
            return 'subquery';
        }

        if ($operatorType->isNull()->yes() && $valueType->isNull()->yes()) {
            return 'eloquent';
        }

        return 'both';
    }
}
