<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Concerns;

use Closure;
use Hypervel\Container\Container;
use Hypervel\Database\Eloquent\Attributes\ScopedBy;
use Hypervel\Database\Eloquent\Builder;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\Scope;
use Hypervel\Support\Attributes\BootOnly;
use Hypervel\Support\Collection;
use Hypervel\Support\Reflector;
use InvalidArgumentException;
use ReflectionAttribute;
use ReflectionClass;

use function class_exists;
use function get_parent_class;
use function is_null;
use function is_string;
use function is_subclass_of;
use function spl_object_id;

trait HasGlobalScopes
{
    /**
     * Boot the has global scopes trait for a model.
     */
    public static function bootHasGlobalScopes(): void
    {
        static::addGlobalScopes(static::resolveGlobalScopeAttributes());
    }

    /**
     * Resolve the global scope class names from the attributes.
     *
     * @return array<int, class-string<Scope<static>>>
     */
    public static function resolveGlobalScopeAttributes(): array
    {
        $attributes = [];

        // Read from the class and from every trait it uses, including a trait used by another trait.
        foreach (Reflector::classAndTraits(new ReflectionClass(static::class)) as $source) {
            $attributes = [...$attributes, ...$source->getAttributes(ScopedBy::class, ReflectionAttribute::IS_INSTANCEOF)];
        }

        $isEloquentGrandchild = is_subclass_of(static::class, Model::class)
            && get_parent_class(static::class) !== Model::class;

        return (new Collection($attributes))->map(fn ($attribute) => $attribute->getArguments())
            ->flatten()
            ->when($isEloquentGrandchild, function (Collection $attributes) {
                // @phpstan-ignore staticMethod.nonObject ($isEloquentGrandchild guarantees parent exists and is Model subclass)
                return (new Collection(get_parent_class(static::class)::resolveGlobalScopeAttributes()))
                    ->merge($attributes);
            })
            ->all();
    }

    /**
     * Register a new global scope on the model.
     *
     * The scope persists in a static property for the worker lifetime and
     * applies to every query for this model class across all coroutines.
     *
     * @param (Closure(Builder<static>): mixed)|Scope<static>|string $scope
     * @param null|(Closure(Builder<static>): mixed)|Scope<static> $implementation
     *
     * @throws InvalidArgumentException
     */
    #[BootOnly]
    public static function addGlobalScope(Scope|Closure|string $scope, Scope|Closure|null $implementation = null): mixed
    {
        if (is_string($scope) && ($implementation instanceof Closure || $implementation instanceof Scope)) {
            return static::$globalScopes[static::class][$scope] = $implementation;
        }
        if ($scope instanceof Closure) {
            return static::$globalScopes[static::class][spl_object_id($scope)] = $scope;
        }
        if ($scope instanceof Scope) {
            return static::$globalScopes[static::class][$scope::class] = $scope;
        }
        if (class_exists($scope) && is_subclass_of($scope, Scope::class)) {
            // Unlike Laravel, the container builds the scope, so one named in #[ScopedBy] can take dependencies.
            return static::$globalScopes[static::class][$scope] = Container::getInstance()->make($scope);
        }

        throw new InvalidArgumentException('Global scope must be an instance of Closure or Scope or be a class name of a class extending ' . Scope::class);
    }

    /**
     * Register multiple global scopes on the model.
     *
     * Named entries take a scope instance or closure. Supply class names
     * without a key. Each scope persists for the worker lifetime.
     *
     * @param array<array-key, class-string<Scope<static>>|(Closure(Builder<static>): mixed)|Scope<static>> $scopes
     */
    #[BootOnly]
    public static function addGlobalScopes(array $scopes): void
    {
        foreach ($scopes as $key => $scope) {
            if (is_string($key)) {
                // @phpstan-ignore argument.type (Named entries supply a scope instance or closure.)
                static::addGlobalScope($key, $scope);
            } else {
                static::addGlobalScope($scope);
            }
        }
    }

    /**
     * Determine if a model has a global scope.
     *
     * @param int|string $scope the scope's class name, or the name it was registered under
     */
    public static function hasGlobalScope(int|string $scope): bool
    {
        return ! is_null(static::getGlobalScope($scope));
    }

    /**
     * Get a global scope registered with the model.
     *
     * Unlike Laravel, a scope object is not accepted: only its class name was read.
     *
     * @param int|string $scope the scope's class name, or the name it was registered under
     * @return null|(Closure(Builder<static>): mixed)|Scope<static>
     */
    public static function getGlobalScope(int|string $scope): Scope|Closure|null
    {
        // Read directly: a dot path would split a scope name that contains a dot.
        return static::$globalScopes[static::class][$scope] ?? null;
    }

    /**
     * Get all of the global scopes that are currently registered.
     *
     * @return array<class-string<Model>, array<int|string, Closure|Scope<*>>>
     */
    public static function getAllGlobalScopes(): array
    {
        return static::$globalScopes;
    }

    // Unlike Laravel, there is no setAllGlobalScopes(): replacing the registry changes every model's
    // queries in the worker. Model::flushState() resets it between tests.

    /**
     * Get the global scopes for this class instance.
     *
     * @return array<int|string, Closure|Scope<static>>
     */
    public function getGlobalScopes(): array
    {
        return static::$globalScopes[static::class] ?? [];
    }
}
