<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Relations;

use BadMethodCallException;
use Closure;
use DateTimeInterface;
use Hypervel\Context\CoroutineContext;
use Hypervel\Contracts\Database\Eloquent\Builder as BuilderContract;
use Hypervel\Contracts\Database\Query\Expression as ExpressionContract;
use Hypervel\Database\Eloquent\ArrayReader;
use Hypervel\Database\Eloquent\Builder;
use Hypervel\Database\Eloquent\Collection as EloquentCollection;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\ModelNotFoundException;
use Hypervel\Database\MultipleRecordsFoundException;
use Hypervel\Database\PdoConnection;
use Hypervel\Database\Query\Builder as QueryBuilder;
use Hypervel\Database\Query\Expression;
use Hypervel\Support\Attributes\BootOnly;
use Hypervel\Support\Collection as BaseCollection;
use Hypervel\Support\Traits\ForwardsCalls;
use Hypervel\Support\Traits\Macroable;
use InvalidArgumentException;
use Stringable;

use function array_chunk;
use function array_first;
use function asort;
use function count;
use function in_array;
use function is_array;
use function is_int;
use function is_null;
use function is_object;
use function is_string;
use function spl_object_id;
use function sprintf;
use function strrpos;
use function strtolower;
use function substr;

/**
 * @template TRelatedModel of Model
 * @template TDeclaringModel of Model
 * @template TResult
 *
 * @mixin Builder<TRelatedModel>
 */
abstract class Relation implements BuilderContract
{
    use ForwardsCalls, Macroable {
        Macroable::__call as macroCall;
    }

    /**
     * The Eloquent query builder instance.
     *
     * @var Builder<TRelatedModel>
     */
    protected Builder $query;

    /**
     * The parent model instance.
     *
     * @var TDeclaringModel
     */
    protected Model $parent;

    /**
     * The related model instance.
     *
     * @var TRelatedModel
     */
    protected Model $related;

    /**
     * Indicates whether the eagerly loaded relation should implicitly return an empty collection.
     */
    protected bool $eagerKeysWereEmpty = false;

    /**
     * The parent models whose keys were read for the eager constraints, held until they are matched.
     *
     * @var null|array<array-key, Model>
     */
    protected ?array $eagerModels = null;

    /**
     * The name of the key that was read from the eager models.
     */
    protected ?string $eagerKeyName = null;

    /**
     * The key read from each eager model, under the model's own array key.
     *
     * @var array<array-key, mixed>
     */
    protected array $eagerKeys = [];

    /**
     * The context key for storing whether constraints are enabled.
     */
    protected const string CONSTRAINTS_CONTEXT_KEY = '__database.relation.constraints';

    /**
     * The context key for the model whose relation is being built without constraints.
     */
    protected const string UNCONSTRAINED_MODEL_CONTEXT_KEY = '__database.relation.unconstrained_model';

    /**
     * The builder methods that build or write a row, in lowercase, which a relation never forwards.
     *
     * The related model's builder knows nothing of the parent, so a row made through it is
     * not linked. A relation that can link the row defines the method itself.
     *
     * @var array<string, true>
     */
    public const array UNLINKED_WRITES = [
        'make' => true,
        'newmodelinstance' => true,
        'create' => true,
        'forcecreate' => true,
        'firstornew' => true,
        'firstorcreate' => true,
        'forcefirstorcreate' => true,
        'createorfirst' => true,
        'forcecreateorfirst' => true,
        'updateorcreate' => true,
        'forceupdateorcreate' => true,
        'restoreorcreate' => true,
        'forcerestoreorcreate' => true,
        'createorrestore' => true,
        'forcecreateorrestore' => true,
        'insert' => true,
        'insertgetid' => true,
        'insertorignore' => true,
        'insertorignorereturning' => true,
        'insertorignoreusing' => true,
        'insertreturning' => true,
        'insertusing' => true,
        // The ClickHouse builder's inserts.
        'insertrows' => true,
        'insertrowswithoutwaiting' => true,
        'insertformat' => true,
        'upsert' => true,
        'updateorinsert' => true,
        'fillforinsert' => true,
        'fillandinsert' => true,
        'fillandinsertgetid' => true,
        'fillandinsertorignore' => true,
        'truncate' => true,
    ];

    /**
     * An array to map morph names to their class names in the database.
     *
     * @var array<string, class-string<Model>>
     */
    protected static array $morphMap = [];

    /**
     * The morph name of each mapped class.
     *
     * @var array<class-string<Model>, string>
     */
    protected static array $morphAliases = [];

    /**
     * Prevents morph relationships without a morph map.
     */
    protected static bool $requireMorphMap = false;

    /**
     * The count of self joins.
     */
    protected static int $selfJoinCount = 0;

    /**
     * Create a new relation instance.
     *
     * @param Builder<TRelatedModel> $query
     * @param TDeclaringModel $parent
     */
    public function __construct(Builder $query, Model $parent)
    {
        $this->query = $query;
        $this->parent = $parent;
        $this->related = $query->getModel();

        $this->addConstraints();
    }

    /**
     * Run a callback with constraints disabled on the relation.
     *
     * @template TReturn of mixed
     *
     * @param Closure(): TReturn $callback
     * @return TReturn
     */
    public static function noConstraints(Closure $callback): mixed
    {
        return static::withoutConstraints($callback, null);
    }

    /**
     * Run a callback that builds a relation of the given model without constraints.
     *
     * Relations of other models built inside the callback keep their constraints, so a relation
     * definition that queries another model's relation reads that model's related rows.
     *
     * @template TReturn of mixed
     *
     * @param Closure(): TReturn $callback
     * @return TReturn
     */
    public static function noConstraintsForRelation(Closure $callback, Model $model): mixed
    {
        return static::withoutConstraints($callback, $model);
    }

    /**
     * Run a callback with the configured relation constraints.
     *
     * @template TReturn of mixed
     *
     * @param Closure(): TReturn $callback
     * @return TReturn
     */
    protected static function withoutConstraints(Closure $callback, ?Model $model): mixed
    {
        $previous = CoroutineContext::get(static::CONSTRAINTS_CONTEXT_KEY, true);
        $previousModel = CoroutineContext::get(static::UNCONSTRAINED_MODEL_CONTEXT_KEY);

        CoroutineContext::set(static::CONSTRAINTS_CONTEXT_KEY, false);
        CoroutineContext::set(static::UNCONSTRAINED_MODEL_CONTEXT_KEY, $model);

        // When resetting the relation where clause, we want to shift the first element
        // off of the bindings, leaving only the constraints that the developers put
        // as "extra" on the relationships, and not original relation constraints.
        try {
            return $callback();
        } finally {
            CoroutineContext::set(static::CONSTRAINTS_CONTEXT_KEY, $previous);
            CoroutineContext::set(static::UNCONSTRAINED_MODEL_CONTEXT_KEY, $previousModel);
        }
    }

    /**
     * Run a callback with constraints enabled on the relation.
     *
     * @template TReturn of mixed
     *
     * @param Closure(): TReturn $callback
     * @return TReturn
     */
    public static function withConstraints(Closure $callback): mixed
    {
        $previous = CoroutineContext::get(static::CONSTRAINTS_CONTEXT_KEY, true);

        CoroutineContext::set(static::CONSTRAINTS_CONTEXT_KEY, true);

        try {
            return $callback();
        } finally {
            CoroutineContext::set(static::CONSTRAINTS_CONTEXT_KEY, $previous);
        }
    }

    // Unlike Laravel, there is no withConstraintsForNestedRelation(): a relation of any model other than the
    // one being built keeps its constraints without being wrapped, however it is queried.

    /**
     * Determine if constraints should be added to the relation query.
     *
     * Pass the model the relation is defined on. Unlike Laravel, while the framework builds one model's
     * relation for an eager load or an existence query, a relation of any other model keeps its constraints.
     */
    public static function shouldAddConstraints(?Model $model = null): bool
    {
        if (CoroutineContext::get(static::CONSTRAINTS_CONTEXT_KEY, true)) {
            return true;
        }

        $unconstrained = CoroutineContext::get(static::UNCONSTRAINED_MODEL_CONTEXT_KEY);

        return $model !== null && $unconstrained !== null && $unconstrained !== $model;
    }

    /**
     * Set the base constraints on the relation query.
     */
    abstract public function addConstraints(): void;

    /**
     * Constrain a relation by key without matching unrelated rows with a null foreign key.
     *
     * @param Builder<*>|QueryBuilder<*, *, *> $query
     */
    protected function addKeyConstraint(Builder|QueryBuilder $query, string $column, mixed $key): void
    {
        if ($key === null) {
            $query->whereRaw('0 = 1');
        } else {
            $query->where($column, '=', $key);
        }
    }

    /**
     * Prepare a key that links two models for a query.
     */
    protected function prepareOwnerKey(Model $owner, string $name, mixed $key): mixed
    {
        if ($key instanceof DateTimeInterface) {
            return $owner->ensureDateKeyIsExact($key);
        }

        return $key === null || is_string($key) || ! $owner->shouldBindKeyAsString($name)
            ? $key
            : Model::normalizeKeyValue($key, 'string');
    }

    /**
     * Set the constraints for an eager load of the relation.
     *
     * @param array<array-key, TDeclaringModel> $models
     */
    abstract public function addEagerConstraints(array $models): void;

    /**
     * Initialize the relation on a set of models.
     *
     * @template TKey of array-key
     *
     * @param array<TKey, TDeclaringModel> $models
     * @return array<TKey, TDeclaringModel>
     */
    abstract public function initRelation(array $models, string $relation): array;

    /**
     * Match the eagerly loaded results to their parents.
     *
     * @template TKey of array-key
     *
     * @param array<TKey, TDeclaringModel> $models
     * @param EloquentCollection<int, TRelatedModel> $results
     * @return array<TKey, TDeclaringModel>
     */
    abstract public function match(array $models, EloquentCollection $results, string $relation): array;

    /**
     * Get the results of the relationship.
     *
     * @return TResult
     */
    abstract public function getResults();

    /**
     * Get the relationship for eager loading.
     *
     * @return EloquentCollection<int, TRelatedModel>
     */
    public function getEager(): EloquentCollection
    {
        return $this->eagerKeysWereEmpty
            ? $this->related->newCollection()
            : $this->get();
    }

    /**
     * Execute the query and get the first result if it's the sole matching record.
     *
     * @param array<int, ExpressionContract|string>|string $columns
     * @return TRelatedModel
     *
     * @throws ModelNotFoundException<TRelatedModel>
     * @throws MultipleRecordsFoundException
     */
    public function sole(array|string $columns = ['*']): Model
    {
        // Relation::get() requires an array natively, unlike Laravel's untyped version.
        $results = $this->limit(2)->get(is_array($columns) ? $columns : [$columns])->all();

        $count = count($results);

        if ($count === 0) {
            throw (new ModelNotFoundException)->setModel($this->related::class);
        }

        if ($count > 1) {
            throw new MultipleRecordsFoundException($count);
        }

        return array_first($results);
    }

    /**
     * Read arrays through this relationship, including its pivot or through keys.
     */
    public function asArray(): ArrayReader
    {
        return new ArrayReader(clone $this);
    }

    /**
     * Execute the query as a "select" statement.
     *
     * @param array<int, ExpressionContract|string> $columns
     * @return EloquentCollection<int, TRelatedModel>
     */
    public function get(array $columns = ['*']): BaseCollection
    {
        return $this->query->get($columns);
    }

    /**
     * Touch all of the related models for the relationship.
     */
    public function touch(): void
    {
        $columns = $this->getTouchAttributes($this->getRelated());

        if ($columns !== []) {
            $this->query->withoutGlobalScopes()->update($columns);
        }
    }

    /**
     * Get the timestamp to write when touching the related model.
     *
     * @return array<array-key, string>
     */
    protected function getTouchAttributes(Model $model): array
    {
        if ($model::isIgnoringTouch()) {
            return [];
        }

        $column = $model->getUpdatedAtColumn();

        return $column === null || $column === '' ? [] : [$column => $model->freshTimestampString()];
    }

    /**
     * Update related keys, splitting unbounded queries at the statement binding limit.
     *
     * @param Builder<TRelatedModel> $query
     * @param BaseCollection<array-key, mixed> $keys
     * @param array<array-key, mixed> $values
     */
    protected function updateRelatedKeys(Builder $query, string $column, BaseCollection $keys, array $values): void
    {
        if ($keys->isEmpty()) {
            return;
        }

        // Prepare scopes once so counting bindings and splitting the update do not replay them.
        $query = $query->applyScopes()->withoutGlobalScopes();
        $connection = $query->getConnection();
        $base = $query->getQuery();

        // Limits and offsets select across the whole list and must not be reapplied per chunk.
        $size = $connection instanceof PdoConnection && $base->limit === null && $base->offset === null
            ? $connection->maxBindings() - count($values) - count($base->getBindings())
            : $keys->count();

        // @phpstan-ignore argument.type (each chunk needs room for a key and PHP rejects an exhausted binding limit)
        foreach (array_chunk($keys->all(), $size) as $chunk) {
            (clone $query)->whereIn($column, $chunk)->update($values);
        }
    }

    // Unlike Laravel, there is no rawUpdate(): it was an Eloquent update without global scopes, and nothing
    // about it was raw. Write withoutGlobalScopes()->update().

    /**
     * Add the constraints for a relationship count query.
     *
     * @param Builder<TRelatedModel> $query
     * @param Builder<TDeclaringModel> $parentQuery
     * @return Builder<TRelatedModel>
     */
    public function getRelationExistenceCountQuery(Builder $query, Builder $parentQuery): Builder
    {
        return $this->getRelationExistenceQuery(
            $query,
            $parentQuery,
            new Expression('count(*)')
        )->setBindings([], 'select');
    }

    /**
     * Add the constraints for an internal relationship existence query.
     *
     * Essentially, these queries compare on column names like whereColumn.
     *
     * @param Builder<TRelatedModel> $query
     * @param Builder<TDeclaringModel> $parentQuery
     * @return Builder<TRelatedModel>
     */
    public function getRelationExistenceQuery(Builder $query, Builder $parentQuery, mixed $columns = ['*']): Builder
    {
        return $query->select($columns)->whereColumn(
            $parentQuery->qualifyColumn($this->getQualifiedParentKeyName()),
            '=',
            $this->getExistenceCompareKey() // @phpstan-ignore method.notFound (defined in subclasses)
        );
    }

    /**
     * Get a relationship join table hash.
     */
    public function getRelationCountHash(bool $incrementJoinCount = true): string
    {
        return 'hypervel_reserved_' . ($incrementJoinCount ? static::$selfJoinCount++ : static::$selfJoinCount);
    }

    /**
     * Get all of the primary keys for an array of models.
     *
     * @param array<array-key, Model> $models
     * @return array<int, mixed>
     */
    protected function getKeys(array $models, ?string $key = null): array
    {
        $keys = $integers = $strings = $objects = $others = $values = [];
        $position = 0;

        // Unlike Laravel, integer, string and object keys are deduplicated through array lookups, so the cost
        // does not grow with the square of the model count. Each key keeps the position of its first model.
        foreach ($models as $index => $model) {
            $value = $values[$index] = $key !== null ? $model->getIdentifier($key) : $model->getKey();

            if (is_int($value)) {
                if (! isset($integers[$value])) {
                    $integers[$value] = true;
                    $keys[$position] = $value;
                }
            } elseif (is_string($value)) {
                if (! isset($strings[$value])) {
                    $strings[$value] = true;
                    $keys[$position] = $value;
                }
            } elseif (is_object($value)) {
                if (! isset($objects[$id = spl_object_id($value)])) {
                    $objects[$id] = true;
                    $keys[$position] = $value;
                }
            } elseif (! in_array($value, $others, true)) {
                $others[] = $value;
                $keys[$position] = $value;
            }

            ++$position;
        }

        asort($keys, SORT_REGULAR);

        $this->rememberEagerKeys($models, $key, $values);

        return $keys;
    }

    /**
     * Get the keys of an array of models as they are bound in a query.
     *
     * @param array<array-key, Model> $models
     * @return array<int, mixed>
     */
    protected function getKeysForQuery(array $models, string $key): array
    {
        $keys = $this->getKeys($models, $key);

        return $models === [] ? $keys : array_first($models)->prepareKeysForQuery($key, $keys);
    }

    /**
     * Remember the key read from each of the given models for the eager constraints.
     *
     * @param array<array-key, Model> $models
     * @param array<array-key, mixed> $keys
     */
    protected function rememberEagerKeys(array $models, ?string $name, array $keys): void
    {
        $this->eagerModels = $models;
        $this->eagerKeyName = $name;
        $this->eagerKeys = $keys;
    }

    /**
     * Take the keys remembered for the given models, so matching does not read each one again.
     *
     * Unlike Laravel, a key changed between the eager constraints and the match is not read a second time.
     *
     * @param array<array-key, Model> $models
     * @return null|array<array-key, mixed> null unless these models' keys were read under the given name
     */
    protected function takeEagerKeys(array $models, ?string $name): ?array
    {
        $keys = $name === $this->eagerKeyName && $models === $this->eagerModels ? $this->eagerKeys : null;

        $this->eagerModels = $this->eagerKeyName = null;
        $this->eagerKeys = [];

        return $keys;
    }

    /**
     * Get the query builder that will contain the relationship constraints.
     *
     * @return Builder<TRelatedModel>
     */
    protected function getRelationQuery(): Builder
    {
        return $this->query;
    }

    /**
     * Get the underlying query for the relation.
     *
     * @return Builder<TRelatedModel>
     */
    public function getQuery(): Builder
    {
        return $this->query;
    }

    /**
     * Get the base query builder driving the Eloquent builder.
     */
    public function getBaseQuery(): QueryBuilder
    {
        return $this->query->getQuery();
    }

    /**
     * Get a base query builder instance.
     */
    public function toBase(): QueryBuilder
    {
        return $this->query->toBase();
    }

    /**
     * Get the parent model of the relation.
     *
     * @return TDeclaringModel
     */
    public function getParent(): Model
    {
        return $this->parent;
    }

    /**
     * Get the fully-qualified parent key name.
     */
    public function getQualifiedParentKeyName(): string
    {
        return $this->parent->getQualifiedKeyName();
    }

    /**
     * Get the related model of the relation.
     *
     * @return TRelatedModel
     */
    public function getRelated(): Model
    {
        return $this->related;
    }

    /**
     * Get the class name of the related model.
     *
     * @return class-string<TRelatedModel>
     */
    public function getRelatedClass(): string
    {
        return $this->related::class;
    }

    /**
     * Get the name of the "created at" column.
     */
    public function createdAt(): ?string
    {
        return $this->parent->getCreatedAtColumn();
    }

    /**
     * Get the name of the "updated at" column.
     */
    public function updatedAt(): ?string
    {
        return $this->parent->getUpdatedAtColumn();
    }

    /**
     * Get the name of the related model's "updated at" column.
     */
    public function relatedUpdatedAt(): ?string
    {
        return $this->related->getUpdatedAtColumn();
    }

    /**
     * Add a whereIn eager constraint for the given set of model keys to be loaded.
     *
     * @param array<int, mixed> $modelKeys
     * @param null|Builder<TRelatedModel> $query
     */
    protected function whereInEager(string $whereIn, string $key, array $modelKeys, ?Builder $query = null): void
    {
        ($query ?? $this->query)->{$whereIn}($key, $modelKeys);

        if ($modelKeys === []) {
            $this->eagerKeysWereEmpty = true;
        }
    }

    /**
     * Get the name of the "where in" method for eager loading.
     */
    protected function whereInMethod(Model $model, string $key): string
    {
        return $model->hasPrimaryKey()
            && $model->getKeyName() === $this->unqualifyColumn($key)
            && in_array($model->getKeyType(), ['int', 'integer'], true)
                ? 'whereIntegerInRaw'
                : 'whereIn';
    }

    /**
     * Get the column name without its table or schema.
     */
    protected function unqualifyColumn(string $column): string
    {
        $dot = strrpos($column, '.');

        return $dot === false ? $column : substr($column, $dot + 1);
    }

    /**
     * Prevent polymorphic relationships from being used without model mappings.
     *
     * The flag persists in a static property for the worker lifetime and
     * applies to every polymorphic resolution across all coroutines.
     */
    #[BootOnly]
    public static function requireMorphMap(bool $requireMorphMap = true): void
    {
        static::$requireMorphMap = $requireMorphMap;
    }

    /**
     * Determine if polymorphic relationships require explicit model mapping.
     */
    public static function requiresMorphMap(): bool
    {
        return static::$requireMorphMap;
    }

    /**
     * Define the morph map for polymorphic relations and require all morphed models to be explicitly mapped.
     *
     * Sets both worker-wide morph state (requireMorphMap + morphMap) shared by
     * every coroutine.
     *
     * @param array<string, class-string<Model>> $map
     * @return array<string, class-string<Model>>
     */
    #[BootOnly]
    public static function enforceMorphMap(array $map, bool $merge = true): array
    {
        static::requireMorphMap();

        return static::morphMap($map, $merge);
    }

    /**
     * Set or get the morph map for polymorphic relations.
     *
     * A given map persists in a static property for the worker lifetime and
     * applies to every polymorphic resolution across all coroutines.
     *
     * Unlike Laravel, an alias is a non-empty string, a class has one alias, and an alias is
     * never guessed from a list of classes. Two aliases for one class would leave the rows
     * stored under one of them out of every query made from that class.
     *
     * @param null|array<string, class-string<Model>> $map
     * @return array<string, class-string<Model>>
     *
     * @throws InvalidArgumentException
     */
    #[BootOnly(whenNotDefault: 'map')]
    public static function morphMap(?array $map = null, bool $merge = true): array
    {
        if ($map === null) {
            return static::$morphMap;
        }

        $classes = $merge ? static::$morphMap : [];
        $aliases = $merge ? static::$morphAliases : [];

        foreach ($map as $alias => $class) {
            // PHP turns a key such as '1' into an integer, so no alias is written as one.
            if (! is_string($alias) || $alias === '') {
                throw new InvalidArgumentException(sprintf(
                    'The morph alias of [%s] must be a non-empty string that is not an integer, as in [\'post\' => Post::class].',
                    $class,
                ));
            }

            if (isset($classes[$alias]) && $classes[$alias] !== $class) {
                throw new InvalidArgumentException("The morph alias [{$alias}] is already mapped to [{$classes[$alias]}].");
            }

            if (isset($aliases[$class]) && $aliases[$class] !== $alias) {
                throw new InvalidArgumentException("The class [{$class}] already has the morph alias [{$aliases[$class]}].");
            }

            $classes[$alias] = $class;
            $aliases[$class] = $alias;
        }

        static::$morphAliases = $aliases;

        return static::$morphMap = $classes;
    }

    /**
     * Get the model associated with a custom polymorphic type.
     *
     * @return null|class-string<Model>
     */
    public static function getMorphedModel(?string $alias): ?string
    {
        if (is_null($alias)) {
            return null;
        }

        return static::$morphMap[$alias] ?? null;
    }

    /**
     * Get the morph alias for a class or return the supplied name unchanged.
     */
    public static function getMorphAlias(string $className): string
    {
        return static::$morphAliases[$className] ?? $className;
    }

    /**
     * Apply query-time casts to the relationship.
     *
     * @param array<array-key, list{string, ...<int|string>}|string|Stringable> $casts
     * @return $this
     */
    public function withCasts(array $casts): static
    {
        $this->query->withCasts($casts);

        // Creation helpers use this model, so follow the query's isolated cast changes.
        $this->related = $this->query->getModel();

        return $this;
    }

    /**
     * Clone the relationship.
     */
    public function clone(): static
    {
        return clone $this;
    }

    /**
     * Flush all static state.
     */
    public static function flushState(): void
    {
        static::$morphMap = [];
        static::$morphAliases = [];
        static::$requireMorphMap = false;
        static::$selfJoinCount = 0;
        static::flushMacros();
    }

    /**
     * Handle dynamic method calls to the relationship.
     *
     * @param array<array-key, mixed> $parameters
     */
    public function __call(string $method, array $parameters): mixed
    {
        if (static::hasMacro($method)) {
            return $this->macroCall($method, $parameters);
        }

        if (isset(self::UNLINKED_WRITES[$name = strtolower($method)])) {
            throw new BadMethodCallException(sprintf(
                $name === 'truncate'
                    ? 'Method %s::%s() does not exist: truncate ignores the relation\'s constraints and empties the whole table. Use %s::query()->truncate() to empty the table, or delete() to remove the related rows.'
                    : 'Method %s::%s() does not exist: it would build or write a row that is not linked to the parent model. Use %s::query()->%2$s() for a row without the link.',
                static::class,
                $method,
                $this->related::class,
            ));
        }

        return $this->forwardDecoratedCallTo($this->query, $method, $parameters);
    }

    /**
     * Force a clone of the underlying query builder when cloning.
     */
    public function __clone(): void
    {
        $this->query = clone $this->query;
    }
}
