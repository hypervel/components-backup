<?php

declare(strict_types=1);

namespace Hypervel\PHPStan\Reflection;

use PhpParser\Node\Name;
use PHPStan\Reflection\AttributeReflection;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\Mixin\MixinMethodsClassReflectionExtension;
use PHPStan\Reflection\Mixin\MixinPropertiesClassReflectionExtension;
use PHPStan\Type\ObjectType;

use function array_key_exists;
use function array_values;
use function strcasecmp;

class ReflectionHelper
{
    /** @var array<string, bool> */
    private static array $propertyTagCache = [];

    /** @var array<string, bool> */
    private static array $methodTagCache = [];

    /**
     * Determine whether the given class or its ancestors declare the property with an `@property*` tag, or a mixin has it.
     */
    public static function hasPropertyTag(ClassReflection $classReflection, string $propertyName): bool
    {
        // Hypervel: keyed by the specialization, because a generic class's mixin can depend on its template types.
        $cacheKey = $classReflection->getCacheKey() . '-' . $propertyName;

        if (array_key_exists($cacheKey, self::$propertyTagCache)) {
            return self::$propertyTagCache[$cacheKey];
        }

        return self::$propertyTagCache[$cacheKey] = self::resolvePropertyTag($classReflection, $propertyName);
    }

    /**
     * Resolve whether the class, its ancestors or its mixins declare the property.
     */
    private static function resolvePropertyTag(ClassReflection $classReflection, string $propertyName): bool
    {
        if (array_key_exists($propertyName, $classReflection->getPropertyTags())) {
            return true;
        }

        foreach ($classReflection->getAncestors() as $ancestor) {
            if (array_key_exists($propertyName, $ancestor->getPropertyTags())) {
                return true;
            }
        }

        // @phpstan-ignore phpstanApi.constructor (Reuses PHPStan's mixin lookup, which also checks traits and parents.), phpstanApi.method (Same mixin lookup.)
        return (new MixinPropertiesClassReflectionExtension([$classReflection->getName()]))
            ->hasProperty($classReflection, $propertyName);
    }

    /**
     * Determine whether the given class or its ancestors declare the method with an `@method` tag, or a mixin has it.
     */
    public static function hasMethodTag(ClassReflection $classReflection, string $methodName): bool
    {
        // Hypervel: keyed by the specialization, because a generic class's mixin can depend on its template types.
        $cacheKey = $classReflection->getCacheKey() . '-' . $methodName;

        if (array_key_exists($cacheKey, self::$methodTagCache)) {
            return self::$methodTagCache[$cacheKey];
        }

        return self::$methodTagCache[$cacheKey] = self::resolveMethodTag($classReflection, $methodName);
    }

    /**
     * Resolve whether the class, its ancestors or its mixins declare the method.
     */
    private static function resolveMethodTag(ClassReflection $classReflection, string $methodName): bool
    {
        if (array_key_exists($methodName, $classReflection->getMethodTags())) {
            return true;
        }

        foreach ($classReflection->getAncestors() as $ancestor) {
            if (array_key_exists($methodName, $ancestor->getMethodTags())) {
                return true;
            }
        }

        // @phpstan-ignore phpstanApi.constructor (Reuses PHPStan's mixin lookup, which also checks traits and parents.), phpstanApi.method (Same mixin lookup.)
        return (new MixinMethodsClassReflectionExtension([$classReflection->getName()]))
            ->hasMethod($classReflection, $methodName);
    }

    /**
     * Determine whether the static call target names the given facade.
     */
    public static function isFacade(Name $class, string $facade): bool
    {
        $className = $class->toString();

        if ($className === $facade) {
            return true;
        }

        return (new ObjectType($facade))->isSuperTypeOf(new ObjectType($className))->yes();
    }

    /**
     * Get a class followed by the traits it uses, directly or through another trait, as Reflector::classAndTraits() does.
     *
     * The nearest come first and each appears once. The runtime reads a class-level attribute from these.
     *
     * @return list<ClassReflection>
     */
    public static function classAndTraits(ClassReflection $classReflection): array
    {
        $sources = [$classReflection->getName() => $classReflection];
        $pending = $classReflection->getTraits();

        while ($pending !== []) {
            $next = [];

            foreach ($pending as $trait) {
                if (! isset($sources[$trait->getName()])) {
                    $sources[$trait->getName()] = $trait;
                    $next = [...$next, ...array_values($trait->getTraits())];
                }
            }

            $pending = $next;
        }

        return array_values($sources);
    }

    /**
     * Find the nearest attribute on each class and the traits it uses, as ClassMetadataCache does.
     *
     * Return the attribute, the class the runtime treats as declaring it (the using class for a
     * trait's attribute), and the class or trait whose source declares it.
     *
     * @return null|array{AttributeReflection, ClassReflection, ClassReflection}
     */
    public static function findClassAttribute(ClassReflection $classReflection, string $attributeClass): ?array
    {
        for ($class = $classReflection; $class !== null; $class = $class->getParentClass()) {
            foreach (self::classAndTraits($class) as $source) {
                foreach ($source->getAttributes() as $attribute) {
                    if (strcasecmp($attribute->getName(), $attributeClass) === 0) {
                        return [$attribute, $class, $source];
                    }
                }
            }
        }

        return null;
    }
}
