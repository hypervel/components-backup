<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent;

use Hypervel\Database\Eloquent\Attributes\Appended;
use Hypervel\Database\Eloquent\Attributes\Boot;
use Hypervel\Database\Eloquent\Attributes\Initialize;
use Hypervel\Database\Eloquent\Attributes\Scope;
use Hypervel\Database\Eloquent\Attributes\Touches;
use Hypervel\Database\Eloquent\Casts\Attribute;
use Hypervel\Database\Eloquent\Columns\Fillable;
use Hypervel\Database\Eloquent\Relations\Relation;
use LogicException;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;

use function array_flip;
use function array_intersect_key;
use function array_keys;
use function array_map;
use function class_exists;
use function is_a;
use function reset;
use function sprintf;
use function strtolower;

/**
 * What the methods of one model class are, read from their declarations in one pass.
 *
 * It holds only what the declarations say. A name that follows from a setting or from the model's
 * columns, such as the attribute an accessor serves, is worked out by the reader.
 *
 * @internal
 */
class ModelMethods
{
    /**
     * Create the record of a model class's methods.
     *
     * @param list<ReflectionMethod> $boot the methods that boot the class
     * @param list<string> $initialize the methods that initialize each instance
     * @param array<string, ReflectionMethod> $accessors the accessor methods, by the name each declares
     * @param list<string> $fillable the accessors marked #[Fillable]
     * @param list<string> $appended the accessors marked #[Appended]
     * @param array<string, class-string<Relation<*, *, *>>> $touches the declared return type of each relation marked #[Touches]
     * @param array<string, true> $scopes the methods marked #[Scope], by name in lower case
     * @param array<string, class-string<Relation<*, *, *>>> $relations the declared return type of each relation method
     */
    public function __construct(
        public readonly array $boot,
        public readonly array $initialize,
        public readonly array $accessors,
        public readonly array $fillable,
        public readonly array $appended,
        public readonly array $touches,
        public readonly array $scopes,
        public readonly array $relations,
    ) {
    }

    /**
     * Read the methods of a model class.
     *
     * @param ReflectionClass<covariant Model> $model
     * @param array<string, trait-string> $traits
     *
     * @throws LogicException
     */
    public static function fromClass(ReflectionClass $model, array $traits): self
    {
        $class = $model->name;
        $conventionalBootMethods = array_flip(array_map(static fn ($trait) => 'boot' . class_basename($trait), $traits));
        $conventionalInitMethods = array_flip(array_map(static fn ($trait) => 'initialize' . class_basename($trait), $traits));

        $boot = $initialize = $accessors = $fillable = $appended = $touches = $scopes = $relations = [];

        foreach ($model->getMethods() as $method) {
            $name = $method->name;
            $markers = [];

            foreach ($method->getAttributes() as $attribute) {
                $markers[$attribute->getName()] = true;
            }

            if (isset($conventionalBootMethods[$name]) || isset($markers[Boot::class])) {
                if (! $method->isStatic() || $method->isPrivate() || $method->getNumberOfRequiredParameters() > 0) {
                    throw new LogicException("Model boot method [{$class}::{$name}()] must be a public or protected static method without required parameters.");
                }

                $boot[] = $method;
            }

            if (isset($conventionalInitMethods[$name]) || isset($markers[Initialize::class])) {
                if ($method->isStatic() || $method->isPrivate() || $method->getNumberOfRequiredParameters() > 0) {
                    throw new LogicException("Model initializer [{$class}::{$name}()] must be a public or protected instance method without required parameters.");
                }

                $initialize[] = $name;
            }

            // The base model's own methods are most of the list, and none is an accessor or carries a marker.
            if ($method->class === Model::class) {
                continue;
            }

            // PHP ignores an attribute it cannot resolve, so a marker without its use line, or misspelled, would do nothing.
            foreach (array_keys($markers) as $marker) {
                if (! class_exists($marker)) {
                    throw new LogicException(sprintf(
                        'The attribute #[%s] on [%s::%s()] names a class that does not exist. Check its use line and its spelling.',
                        $marker,
                        $class,
                        $name,
                    ));
                }
            }

            $returnType = $method->getReturnType();

            // A method is read by its return type only when that says what it gives: one class, never null.
            $returns = $returnType instanceof ReflectionNamedType && ! $returnType->allowsNull() && ! $returnType->isBuiltin()
                ? $returnType->getName()
                : null;

            // The names a method gives its own class are not classes, and looking one up would run the autoloader.
            if ($returns === 'static' || $returns === 'self' || $returns === 'parent') {
                $returns = null;
            }

            // Unlike Laravel, a method that builds an Attribute from arguments, or a static or private
            // one, is a helper: an accessor is called on the model with no arguments.
            $isAccessor = $returns === Attribute::class
                && ! $method->isStatic()
                && ! $method->isPrivate()
                && $method->getNumberOfRequiredParameters() === 0;

            if ($isAccessor) {
                $accessors[$name] = $method;
            }

            $marked = array_intersect_key([Fillable::class => 'Fillable', Appended::class => 'Appended'], $markers);

            if ($marked !== [] && ! $isAccessor) {
                throw new LogicException(sprintf(
                    'The #[%s] method [%s::%s()] must be a public or protected instance method without required parameters that returns [%s].',
                    reset($marked),
                    $class,
                    $name,
                    Attribute::class,
                ));
            }

            if (isset($markers[Fillable::class])) {
                $fillable[] = $name;
            }

            if (isset($markers[Appended::class])) {
                $appended[] = $name;
            }

            if (isset($markers[Scope::class])) {
                if ($method->isStatic() || $method->isPrivate() || $method->getNumberOfParameters() === 0) {
                    throw new LogicException(sprintf(
                        'The #[Scope] method [%s::%s()] must be a public or protected instance method that takes the query as its first parameter.',
                        $class,
                        $name,
                    ));
                }

                $scopes[strtolower($name)] = true;
            }

            // A relation is told by its return type, so a helper or a scope of the same shape is not one.
            $isRelation = $returns !== null
                && $method->isPublic()
                && ! $method->isStatic()
                && $method->getNumberOfRequiredParameters() === 0
                && is_a($returns, Relation::class, true);

            if ($isRelation) {
                $relations[$name] = $returns;
            }

            if (isset($markers[Touches::class])) {
                if (! $isRelation) {
                    throw new LogicException(sprintf(
                        'The #[Touches] method [%s::%s()] must be a public instance method without required parameters whose return type is a relation class.',
                        $class,
                        $name,
                    ));
                }

                $touches[$name] = $returns;
            }
        }

        return new self($boot, $initialize, $accessors, $fillable, $appended, $touches, $scopes, $relations);
    }
}
