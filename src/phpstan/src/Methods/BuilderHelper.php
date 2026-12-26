<?php

declare(strict_types=1);

namespace Hypervel\PHPStan\Methods;

use Hypervel\Database\Eloquent\Attributes\UseEloquentBuilder;
use Hypervel\Database\Eloquent\Builder as EloquentBuilder;
use Hypervel\Database\Eloquent\Model;
use Hypervel\PHPStan\Reflection\AttributeClassNameResolver;
use Hypervel\PHPStan\Reflection\ReflectionHelper;
use LogicException;
use PHPStan\Analyser\OutOfClassScope;
use PHPStan\DependencyInjection\AutowiredService;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ParametersAcceptorSelector;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\Generic\GenericObjectType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\VerbosityLevel;
use ReflectionNamedType;

use function array_keys;
use function count;
use function in_array;
use function is_string;
use function sprintf;
use function strcasecmp;
use function strtolower;

/**
 * Resolve the builders and queries that Eloquent models forward their calls to, as the runtime does.
 */
#[AutowiredService]
class BuilderHelper
{
    /** @var array<class-string, list<string>> */
    private array $passthru = [];

    /** @var array<string, string|Type> */
    private array $builders = [];

    /** @var array<string, string|Type> */
    private array $modelQueryBuilders = [];

    /** @var array<string, Type> */
    private array $builderTypes = [];

    private readonly OutOfClassScope $scope;

    /**
     * Create a builder helper.
     */
    public function __construct(
        private readonly ReflectionProvider $reflectionProvider,
        private readonly AttributeClassNameResolver $attributeClassNames,
    ) {
        $this->scope = new OutOfClassScope;
    }

    /**
     * Determine whether the builder passes the method through to its base query.
     */
    public function isPassthru(ClassReflection $builderClass, string $methodName): bool
    {
        $className = $builderClass->getName();

        if (! isset($this->passthru[$className])) {
            /** @var list<string> $passthru */
            $passthru = $builderClass->getNativeReflection()->getDefaultProperties()['passthru'];

            $this->passthru[$className] = $passthru;
        }

        return in_array(strtolower($methodName), $this->passthru[$className], strict: true);
    }

    /**
     * Return the declared types of the queries a builder forwards to: its stored query, which ordinary
     * forwarded calls run on, and the query passthru calls run on.
     *
     * Builder::__call() passes passthru calls to toBase() and forwards others to the stored query. Read
     * through getMethod(), so a `@method` tag counts, as packages replacing the query layer (such as
     * mongodb/laravel-mongodb) declare it on toBase().
     *
     * @return array{Type, Type}
     */
    public function queryTypes(ClassReflection $builderClass): array
    {
        $storedType = $builderClass->getMethod('getQuery', $this->scope)->getVariants()[0]->getReturnType();
        $baseType = $builderClass->getMethod('toBase', $this->scope)->getVariants()[0]->getReturnType();

        // The inherited toBase() returns the scoped stored query, so its declaration describes that query too.
        if ($builderClass->getNativeMethod('toBase')->getDeclaringClass()->getName() === EloquentBuilder::class) {
            $storedType = TypeCombinator::intersect($storedType, $baseType);

            return [$storedType, $storedType];
        }

        return [$storedType, $baseType];
    }

    /**
     * Bind a forwarded query's row types to the model, without changing raw-query types.
     */
    public function bindQueryRows(Type $queryType, Type $modelType): Type
    {
        $queryClasses = $queryType->getObjectClassReflections();

        if (count($queryClasses) !== 1) {
            return $queryType;
        }

        $queryClass = $queryClasses[0];
        $templates = $queryClass->getTemplateTypeMap();

        if ($templates->getType('TKey') === null || $templates->getType('TValue') === null) {
            return $queryType;
        }

        $types = $queryClass->getActiveTemplateTypeMap()->map(
            static fn (string $name, Type $type): Type => match ($name) {
                'TKey' => new IntegerType,
                'TValue' => $modelType,
                default => $type,
            },
        );

        return new GenericObjectType($queryClass->getName(), $queryClass->typeMapToList($types));
    }

    /**
     * Return the builder type holding the model, as Model::newModelQuery() binds it through setModel().
     *
     * setModel() rebinds only the template mapped to the Eloquent builder's model, so other type arguments
     * and a builder that fixes its model keep their declarations.
     */
    public function getBuilderType(Type $builderType, Type $modelType): Type
    {
        // The base builder holds the model as given. Stub validation relies on this too: it reflects only the
        // stubs, whose Builder declares no setModel().
        if ($builderType->getObjectClassNames() === [EloquentBuilder::class]) {
            return new GenericObjectType(EloquentBuilder::class, [$modelType]);
        }

        // Every builder-of<static> resolution binds a model, so the inference is memoized.
        $cacheKey = $builderType->describe(VerbosityLevel::cache()) . "\0" . $modelType->describe(VerbosityLevel::cache());

        return $this->builderTypes[$cacheKey] ??= ParametersAcceptorSelector::selectFromTypes(
            [$modelType],
            $builderType->getMethod('setModel', $this->scope)->getVariants(),
            false,
        )->getReturnType();
    }

    /**
     * Determine the builder Model::newQuery() returns, which query(), forwarded calls and relations run.
     */
    private function determineBuilder(ClassReflection $modelReflection): string|Type
    {
        return $this->overridingBuilder($modelReflection, 'newQuery')
            ?? ($this->modelQueryBuilders[$modelReflection->getName()] ??= $this->determineModelQueryBuilder($modelReflection));
    }

    /**
     * Determine the builder Model::newModelQuery() returns, which newQuery() and the unscoped queries build on.
     *
     * Without a method override, use the builder named by UseEloquentBuilder or the base builder.
     */
    private function determineModelQueryBuilder(ClassReflection $modelReflection): string|Type
    {
        // The base model, which stands for an unknown model, creates the base builder. Stub validation
        // relies on this too: it reflects only the stubs, whose Model declares no newEloquentBuilder().
        if ($modelReflection->getName() === Model::class) {
            return EloquentBuilder::class;
        }

        return $this->overridingBuilder($modelReflection, 'newModelQuery')
            ?? $this->determineEloquentBuilder($modelReflection);
    }

    /**
     * Determine the builder the model's newEloquentBuilder() creates, which newModelQuery() binds the model to.
     */
    private function determineEloquentBuilder(ClassReflection $modelReflection): string|Type
    {
        $method = $modelReflection->getNativeMethod('newEloquentBuilder');
        $attribute = $this->findUseEloquentBuilder($modelReflection);

        if ($method->getDeclaringClass()->getName() === Model::class) {
            return $attribute === null ? EloquentBuilder::class : $attribute[0]->getName();
        }

        $declaredType = $method->getVariants()[0]->getReturnType();

        if ($attribute === null) {
            return $declaredType;
        }

        [$builderReflection, $attributedClass] = $attribute;
        $declaredClassNames = $declaredType->getObjectClassNames();

        // The override decides on its own, so its declared return is kept. One that reads the attribute, as Nested
        // Set's HasNode does, builds the class it names: a class at or below the override that names a subclass of
        // the declared builder gets that subclass. An override below the attribute replaced it.
        return $attributedClass->is($method->getDeclaringClass()->getName())
            && count($declaredClassNames) === 1
            && $builderReflection->getName() !== $declaredClassNames[0]
            && $builderReflection->is($declaredClassNames[0])
                ? $builderReflection->getName()
                : $declaredType;
    }

    /**
     * Return the builder a model's override of a query factory names: a native return naming a builder subclass.
     *
     * Reflecting an undocumented override resolves the Model stub's builder-of<static> or model-query-of<static>,
     * which calls back here. So only the override's native return is read: a PHPDoc-only narrowing is not seen, and
     * an override declaring the base builder (such as one calling its parent) leaves the builder to the factory it
     * builds on.
     */
    private function overridingBuilder(ClassReflection $modelReflection, string $methodName): ?string
    {
        $method = $modelReflection->getNativeReflection()->getMethod($methodName);

        if ($method->getDeclaringClass()->getName() === Model::class) {
            return null;
        }

        $returnType = $method->getReturnType();

        return $returnType instanceof ReflectionNamedType
            && $this->reflectionProvider->hasClass($returnType->getName())
            && $this->reflectionProvider->getClass($returnType->getName())->isSubclassOfClass($this->reflectionProvider->getClass(EloquentBuilder::class))
                ? $returnType->getName()
                : null;
    }

    /**
     * Mirror Model::resolveCustomBuilderClass(): the model, its traits, then each parent and its traits, nearest first.
     *
     * It instantiates the attribute, so the argument may also be named.
     *
     * @return null|array{ClassReflection, ClassReflection} the builder and the class that declares or imports the attribute
     */
    private function findUseEloquentBuilder(ClassReflection $modelReflection): ?array
    {
        foreach ([$modelReflection, ...$modelReflection->getParents()] as $classReflection) {
            foreach (ReflectionHelper::classAndTraits($classReflection) as $sourceReflection) {
                $attributes = $sourceReflection->getNativeReflection()->getAttributes(UseEloquentBuilder::class);

                if ($attributes === []) {
                    continue;
                }

                $arguments = $attributes[0]->getArgumentsExpressions();

                $name = $this->attributeClassNames->resolve($arguments[0] ?? $arguments['builderClass'] ?? null, $sourceReflection, $modelReflection);

                // ModelDeclarationRule reports an invalid builder. Don't fall through to a parent's attribute.
                if ($name === null || ! $this->reflectionProvider->hasClass($name)) {
                    return null;
                }

                $builder = $this->reflectionProvider->getClass($name);

                return $builder->is(EloquentBuilder::class) ? [$builder, $classReflection] : null;
            }
        }

        return null;
    }

    /**
     * Return the builder type the model creates, with the given model type bound to it.
     *
     * @param bool $modelQuery whether to return newModelQuery()'s builder instead of newQuery()'s
     */
    public function determineBuilderClass(string $modelClassName, Type $modelType, bool $modelQuery = false): ?Type
    {
        $modelReflection = $this->findModel($modelClassName);

        if ($modelReflection === null) {
            return null;
        }

        return $this->builderForModel($modelReflection, $modelType, $modelQuery);
    }

    /**
     * Return the builder type the given model class creates, with the given model type bound to it.
     *
     * @param bool $modelQuery whether to return newModelQuery()'s builder instead of newQuery()'s
     */
    public function builderForModel(ClassReflection $modelReflection, Type $modelType, bool $modelQuery = false): Type
    {
        $modelClassName = $modelReflection->getName();

        $builder = $modelQuery
            ? ($this->modelQueryBuilders[$modelClassName] ??= $this->determineModelQueryBuilder($modelReflection))
            : ($this->builders[$modelClassName] ??= $this->determineBuilder($modelReflection));

        return $this->getBuilderType(is_string($builder) ? new ObjectType($builder) : $builder, $modelType);
    }

    /**
     * Return the builder type the model's newEloquentBuilder() creates, with the given model type bound to it.
     *
     * Unlike determineBuilderClass(), an override of newModelQuery() or newQuery() is not read: neither runs.
     */
    public function determineEloquentBuilderClass(string $modelClassName, Type $modelType): ?Type
    {
        $modelReflection = $this->findModel($modelClassName);

        if ($modelReflection === null) {
            return null;
        }

        $builder = $this->determineEloquentBuilder($modelReflection);

        return $this->getBuilderType(is_string($builder) ? new ObjectType($builder) : $builder, $modelType);
    }

    /**
     * Find the reflection of a model class.
     */
    private function findModel(string $modelClassName): ?ClassReflection
    {
        // Unlike upstream, which crashes, a missing class is left to PHPStan's class.notFound report.
        if (! $this->reflectionProvider->hasClass($modelClassName)) {
            return null;
        }

        $modelReflection = $this->reflectionProvider->getClass($modelClassName);

        return $modelReflection->is(Model::class) ? $modelReflection : null;
    }

    /**
     * Return an active template type from a class ancestor.
     *
     * @param class-string $ancestorClass
     */
    public function templateType(ClassReflection $classReflection, string $ancestorClass, string $templateName): Type
    {
        $type = $classReflection
            ->getAncestorWithClassName($ancestorClass)
            ?->getActiveTemplateTypeMap()
            ->getType($templateName);

        return $type ?? throw new LogicException(sprintf(
            'Template type [%s] is not available for [%s].',
            $templateName,
            $classReflection->getName(),
        ));
    }

    /**
     * Determine whether a class owns a native or documented method, which a forwarded method would not replace.
     */
    public function hasNativeOrDocumentedMethod(ClassReflection $classReflection, string $methodName): bool
    {
        if ($classReflection->hasNativeMethod($methodName)) {
            return true;
        }

        foreach (array_keys($classReflection->getMethodTags()) as $documentedMethod) {
            if (strcasecmp($documentedMethod, $methodName) === 0) {
                return true;
            }
        }

        return false;
    }
}
