<?php

declare(strict_types=1);

namespace Hypervel\PHPStan\Methods;

use Hypervel\Database\Eloquent\Model;
use Hypervel\PHPStan\Properties\ModelHelper;
use Hypervel\PHPStan\Reflection\DynamicRelationMethodReflection;
use LogicException;
use PHPStan\DependencyInjection\AutowiredService;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\MethodsClassReflectionExtension;
use PHPStan\Type\ClosureTypeFactory;
use ReflectionException;

use function array_key_exists;
use function sprintf;

/**
 * Describe the relation methods that Model::__call() handles: the relations that resolveRelationUsing() registers.
 */
#[AutowiredService]
class DynamicRelationMethodExtension implements MethodsClassReflectionExtension
{
    /** @var array<string, false|MethodReflection> */
    private array $methods = [];

    /**
     * Create a dynamic relation method extension.
     */
    public function __construct(
        private readonly ModelHelper $modelHelper,
        private readonly BuilderHelper $builderHelper,
        private readonly ClosureTypeFactory $closureTypeFactory,
    ) {
    }

    /**
     * Determine whether the class's __call() handles the method as a relation.
     */
    public function hasMethod(ClassReflection $classReflection, string $methodName): bool
    {
        return $this->resolveMethod($classReflection, $methodName) !== null;
    }

    /**
     * Return the relation method.
     */
    public function getMethod(ClassReflection $classReflection, string $methodName): MethodReflection
    {
        return $this->resolveMethod($classReflection, $methodName)
            ?? throw new LogicException(sprintf(
                'Dynamic relation method [%s::%s] was not resolved.',
                $classReflection->getName(),
                $methodName,
            ));
    }

    /**
     * Resolve and cache a relation method that __call() handles.
     */
    private function resolveMethod(ClassReflection $classReflection, string $methodName): ?MethodReflection
    {
        if (! $classReflection->is(Model::class)) {
            return null;
        }

        // Keep the exact spelling: resolver names are case-sensitive.
        $cacheKey = $classReflection->getCacheKey() . ':' . $methodName;

        if (array_key_exists($cacheKey, $this->methods)) {
            $cachedMethod = $this->methods[$cacheKey];

            return $cachedMethod === false ? null : $cachedMethod;
        }

        $method = $this->resolveModelMethod($classReflection, $methodName);

        $this->methods[$cacheKey] = $method ?? false;

        return $method;
    }

    /**
     * Resolve a relation that Model::__call() handles before forwarding to the builder: a registered resolver.
     *
     * Model::__callStatic() calls these on a new model, so they are static too.
     */
    private function resolveModelMethod(ClassReflection $classReflection, string $methodName): ?MethodReflection
    {
        if ($this->builderHelper->hasNativeOrDocumentedMethod($classReflection, $methodName)) {
            return null;
        }

        try {
            $resolver = $this->modelHelper->getRelationResolver($classReflection, $methodName);
        } catch (ReflectionException) {
            $resolver = null;
        }

        if ($resolver === null) {
            return null;
        }

        // The resolver is never run; the model call passes the model to it, so it takes no arguments.
        return new DynamicRelationMethodReflection(
            $classReflection,
            $methodName,
            $this->closureTypeFactory->fromClosureObject($resolver)->getReturnType(),
            true,
        );
    }
}
