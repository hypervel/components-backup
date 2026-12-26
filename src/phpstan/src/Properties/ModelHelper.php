<?php

declare(strict_types=1);

namespace Hypervel\PHPStan\Properties;

use Closure;
use Error;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Model;
use Hypervel\PHPStan\Reflection\ReflectionHelper;
use Hypervel\PHPStan\Reflection\SourceFiles;
use Hypervel\PHPStan\Support\RuntimeInputs;
use LogicException;
use PHPStan\Analyser\DeclarationDependencyTracker;
use PHPStan\DependencyInjection\AutowiredService;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use ReflectionException;

use function array_fill_keys;
use function array_keys;
use function method_exists;

/** @internal */
#[AutowiredService]
class ModelHelper
{
    /** @var array<string, Model> */
    private array $instances = [];

    /**
     * Create a new model helper instance.
     */
    public function __construct(
        private DeclarationDependencyTracker $declarationDependencyTracker,
        private ReflectionProvider $reflectionProvider,
        private RuntimeInputs $runtimeInputs,
    ) {
    }

    /**
     * Get the model's instance, created without running its constructor and memoized per class, so callers must
     * treat it as read-only.
     *
     * What the instance reads, such as its connection, table, key and casts, comes from property defaults and
     * method bodies that are not part of the model's declarations, so their files become dependencies of the
     * files depending on the model.
     *
     * @throws ReflectionException
     */
    public function getInstance(ClassReflection $classReflection): Model
    {
        $className = $classReflection->getName();

        if (isset($this->instances[$className])) {
            return $this->instances[$className];
        }

        $model = self::newInstanceWithoutConstructor($classReflection);

        foreach (self::sourceFiles($this->reflectionProvider, $classReflection) as $file) {
            $this->declarationDependencyTracker->trackFileDependency($classReflection, $file);
        }

        return $this->instances[$className] = $model;
    }

    /**
     * Get the resolver that resolveRelationUsing() registered at boot for the model's relation, without running it.
     *
     * @throws ReflectionException when the model cannot be instantiated, so its relations are unknown
     */
    public function getRelationResolver(ClassReflection $classReflection, string $name): ?Closure
    {
        $this->runtimeInputs->track($classReflection);

        $model = $this->getInstance($classReflection);

        return $model->relationResolver($model::class, $name);
    }

    /**
     * Get the files a model instance's settings come from: those of its property defaults and method bodies,
     * and those of the class that declares its columns, which gives it its key, casts and defaults.
     *
     * @return list<string>
     */
    public static function sourceFiles(ReflectionProvider $reflectionProvider, ClassReflection $classReflection): array
    {
        $files = array_fill_keys(SourceFiles::forInstance($reflectionProvider, $classReflection, Model::class), true);
        $attribute = ReflectionHelper::findClassAttribute($classReflection, UseColumns::class);
        $columns = $attribute === null ? [] : ($attribute[0]->getArgumentTypes()['class'] ?? null)?->getConstantStrings() ?? [];

        foreach ($columns as $name) {
            if ($reflectionProvider->hasClass($name->getValue())) {
                $files += array_fill_keys(SourceFiles::forInstance($reflectionProvider, $reflectionProvider->getClass($name->getValue()), Columns::class), true);
            }
        }

        return array_keys($files);
    }

    /**
     * Create a model instance without running its constructor.
     *
     * @throws ReflectionException
     */
    public static function newInstanceWithoutConstructor(ClassReflection $classReflection): Model
    {
        try {
            /** @var Model $model */
            $model = $classReflection->getNativeReflection()->newInstanceWithoutConstructor();
        } catch (Error $error) {
            throw new ReflectionException($error->getMessage(), 0, $error);
        }

        // Initialize key settings in construction order without running arbitrary trait initializers.
        if (method_exists($model, 'initializeHasUniqueStringIds')) {
            $model->initializeHasUniqueStringIds();
        }

        // A model that declares its columns takes its casts and key settings from them, and one that declares
        // them wrongly cannot be constructed. ModelDeclarationRule reports why.
        try {
            $model->initializeDeclaredColumns();
        } catch (LogicException $exception) {
            throw new ReflectionException($exception->getMessage(), 0, $exception);
        }

        $model->initializeModelAttributes();

        return $model;
    }
}
