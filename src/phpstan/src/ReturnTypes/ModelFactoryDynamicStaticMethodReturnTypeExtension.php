<?php

declare(strict_types=1);

namespace Hypervel\PHPStan\ReturnTypes;

use Hypervel\Database\Eloquent\Attributes\UseFactory;
use Hypervel\Database\Eloquent\Factories\Factory;
use Hypervel\Database\Eloquent\Factories\HasFactory;
use Hypervel\Database\Eloquent\Model;
use Hypervel\PHPStan\Reflection\AttributeClassNameResolver;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\DependencyInjection\AutowiredService;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\DynamicStaticMethodReturnTypeExtension;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

use function array_all;
use function array_map;
use function count;

#[AutowiredService]
class ModelFactoryDynamicStaticMethodReturnTypeExtension implements DynamicStaticMethodReturnTypeExtension
{
    /**
     * Create the model factory return type extension.
     */
    public function __construct(
        private ReflectionProvider $reflectionProvider,
        private AttributeClassNameResolver $attributeClassNames,
    ) {
    }

    /**
     * Get the class the extension applies to.
     */
    public function getClass(): string
    {
        return Model::class;
    }

    /**
     * Determine whether the static method is supported.
     */
    public function isStaticMethodSupported(MethodReflection $methodReflection): bool
    {
        return $methodReflection->getName() === 'factory';
    }

    /**
     * Get the model's factory.
     */
    public function getTypeFromStaticMethodCall(
        MethodReflection $methodReflection,
        StaticCall $methodCall,
        Scope $scope,
    ): ?Type {
        return $this->getFactoryType($methodCall, $scope);
    }

    /**
     * Resolve the factory for a factory() call or a relationship's model.
     *
     * @internal
     */
    public function getFactoryType(StaticCall|Type $model, Scope $scope): ?Type
    {
        if ($model instanceof StaticCall) {
            // Unlike upstream, which gives never, a class-string receiver names its model.
            $model = $model->class instanceof Name
                ? new ObjectType($scope->resolveName($model->class))
                : $scope->getType($model->class)->getObjectTypeOrClassStringObjectType();
        }

        $classes = $model->getObjectClassReflections();

        // PHPStan reports a receiver union in which a class has no factory().
        if ($classes === [] || ! array_all($classes, static fn (ClassReflection $class): bool => $class->hasMethod('factory'))) {
            return null;
        }

        return TypeCombinator::union(...array_map(
            function (ClassReflection $classReflection) use ($scope): Type {
                // Unlike upstream's error type, a model whose factory is not known, or whose own factory()
                // implementation decides it, keeps the declared return.
                $factoryReflection = match (true) {
                    // Model::factory() builds the factory the model itself names.
                    $this->usesModelFactoryMethod($classReflection) => $this->getSelectedFactory($classReflection) ?: null,
                    $this->usesHasFactoryMethod($classReflection, 'factory') => $this->getFactoryReflection($classReflection, $scope),
                    default => null,
                };

                // Read through the model's type, so the declared Factory<static> names the called model.
                if ($factoryReflection === null) {
                    return $classReflection->getObjectType()->getMethod('factory', $scope)->getVariants()[0]->getReturnType();
                }

                return $factoryReflection->getObjectType();
            },
            $classes,
        ));
    }

    /**
     * Get the factory the model's factory() call returns.
     */
    private function getFactoryReflection(
        ClassReflection $modelReflection,
        Scope $scope,
    ): ?ClassReflection {
        // An override of newFactory() is the most specific declaration. When the model does not
        // override it, factory() returns the HasFactory TFactory generic.
        $factoryReflection = $this->getFactoryFromMethodReturnType($modelReflection, 'newFactory', $scope);

        if ($factoryReflection !== null) {
            return $factoryReflection;
        }

        // An unresolved UseFactory keeps the declared TFactory instead of guessing by name.
        if ($this->usesHasFactoryMethod($modelReflection, 'newFactory')) {
            $selection = $this->getSelectedFactory($modelReflection);

            if ($selection !== false) {
                return $selection ?? $this->getFactoryFromMethodReturnType($modelReflection, 'factory', $scope);
            }
        }

        // TFactory is bound on the class that uses HasFactory. A subclass that inherits the trait
        // gets the factory of its own conventional name.
        if (! $this->isFactoryGenericBoundTo($modelReflection)) {
            return $this->getFactoryFromNamingConvention($modelReflection)
                ?? $this->getFactoryFromMethodReturnType($modelReflection, 'factory', $scope);
        }

        return $this->getFactoryFromMethodReturnType($modelReflection, 'factory', $scope)
            ?? $this->getFactoryFromNamingConvention($modelReflection);
    }

    /**
     * Determine whether the HasFactory TFactory generic applies to the model itself.
     */
    private function isFactoryGenericBoundTo(ClassReflection $modelReflection): bool
    {
        return $modelReflection->getNativeReflection()->getMethod('factory')->getDeclaringClass()->getName() === $modelReflection->getName();
    }

    /**
     * Determine whether the model's factory() is Model's own, which reads UseFactory from the model alone.
     */
    private function usesModelFactoryMethod(ClassReflection $modelReflection): bool
    {
        return $modelReflection->hasNativeMethod('factory')
            && $modelReflection->getNativeReflection()->getMethod('factory')->getDeclaringClass()->getName() === Model::class;
    }

    /**
     * Determine whether the model's method is HasFactory's own rather than an override.
     */
    private function usesHasFactoryMethod(ClassReflection $modelReflection, string $methodName): bool
    {
        return $modelReflection->hasNativeMethod($methodName)
            && $modelReflection->getNativeReflection()->getMethod($methodName)->getFileName() === $this->reflectionProvider->getClass(HasFactory::class)->getFileName();
    }

    /**
     * Get the model's own UseFactory selection, false when absent or null when unresolved.
     */
    private function getSelectedFactory(ClassReflection $modelReflection): ClassReflection|false|null
    {
        $attributes = $modelReflection->getNativeReflection()->getAttributes(UseFactory::class);

        if ($attributes === []) {
            return false;
        }

        $arguments = $attributes[0]->getArgumentsExpressions();
        $factoryClass = $this->attributeClassNames->resolve($arguments[0] ?? $arguments['factoryClass'] ?? null, $modelReflection, $modelReflection);

        return $factoryClass !== null ? $this->findFactory($factoryClass) : null;
    }

    /**
     * Get the factory named by the factory name resolver.
     */
    private function getFactoryFromNamingConvention(ClassReflection $modelReflection): ?ClassReflection
    {
        // @phpstan-ignore argument.type (the model reflection's name loses its Model bound)
        return $this->findFactory(Factory::resolveFactoryName($modelReflection->getName()));
    }

    /**
     * Get the concrete factory class of the given name.
     */
    private function findFactory(string $className): ?ClassReflection
    {
        // Unlike upstream's class_exists(), this does not load the analyzed factory file.
        if (! $this->reflectionProvider->hasClass($className)) {
            return null;
        }

        $factoryReflection = $this->reflectionProvider->getClass($className);

        if (! $factoryReflection->is(Factory::class) || $factoryReflection->isAbstract()) {
            return null;
        }

        // A class named without template arguments takes their defaults or bounds, as PHPStan resolves
        // a bare generic class name.
        return $factoryReflection->isGeneric() ? $factoryReflection->withTypes([]) : $factoryReflection;
    }

    /**
     * Get the concrete factory a model method declares it returns.
     */
    private function getFactoryFromMethodReturnType(
        ClassReflection $modelReflection,
        string $methodName,
        Scope $scope,
    ): ?ClassReflection {
        if (! $modelReflection->hasMethod($methodName)) {
            return null;
        }

        // Read through the model's type, so a declared static, as in GenericFactory<static>, is the called model.
        $factoryReflections = $modelReflection->getObjectType()
            ->getMethod($methodName, $scope)
            ->getVariants()[0]
            ->getReturnType()
            ->getObjectClassReflections();

        if (count($factoryReflections) !== 1) {
            return null;
        }

        foreach ($factoryReflections as $factoryReflection) {
            if (
                $factoryReflection->is(Factory::class)
                && ! $factoryReflection->isAbstract()
            ) {
                return $factoryReflection;
            }
        }

        return null;
    }
}
