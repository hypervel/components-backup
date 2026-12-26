<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent;

use BadMethodCallException;
use Closure;
use DateTimeInterface;
use Hypervel\Contracts\Database\Eloquent\Builder as BuilderContract;
use Hypervel\Contracts\Database\Eloquent\SupportsPartialRelations;
use Hypervel\Contracts\Database\Query\Expression;
use Hypervel\Database\BinaryParameter;
use Hypervel\Database\Concerns\BuildsQueries;
use Hypervel\Database\Eloquent\Concerns\QueriesRelationships;
use Hypervel\Database\Eloquent\Relations\BelongsTo;
use Hypervel\Database\Eloquent\Relations\BelongsToMany;
use Hypervel\Database\Eloquent\Relations\HasOneOrManyThrough;
use Hypervel\Database\Eloquent\Relations\Relation;
use Hypervel\Database\MultipleRecordsFoundException;
use Hypervel\Database\Query\Builder as QueryBuilder;
use Hypervel\Database\RecordsNotFoundException;
use Hypervel\Database\UniqueConstraintViolationException;
use Hypervel\Pagination\Cursor;
use Hypervel\Pagination\CursorPaginator;
use Hypervel\Pagination\LengthAwarePaginator;
use Hypervel\Pagination\Paginator;
use Hypervel\Support\Collection as BaseCollection;
use Hypervel\Support\LazyCollection;
use Hypervel\Support\Str;
use Hypervel\Support\Traits\ForwardsCalls;
use InvalidArgumentException;
use LogicException;
use ReflectionClass;
use ReflectionException;
use ReflectionMethod;
use SortDirection;
use Stringable;
use UnitEnum;

use function array_diff;
use function array_diff_key;
use function array_filter;
use function array_first;
use function array_flip;
use function array_intersect_key;
use function array_key_exists;
use function array_key_first;
use function array_keys;
use function array_map;
use function array_replace;
use function array_slice;
use function array_unique;
use function array_unshift;
use function array_values;
use function count;
use function explode;
use function func_get_args;
use function func_num_args;
use function Hypervel\Support\enum_value;
use function in_array;
use function is_array;
use function is_bool;
use function is_int;
use function is_iterable;
use function is_null;
use function is_numeric;
use function is_object;
use function is_string;
use function iterator_to_array;
use function method_exists;
use function preg_match;
use function sprintf;
use function str_contains;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strpos;
use function strtolower;
use function substr;

/**
 * Forwarded query methods operate on this builder, so their value type is TModel.
 * Keep toBase() and getQuery() unparameterized because raw queries return stdClass rows.
 *
 * @template TModel of Model
 *
 * @method $this whereCan(UnitEnum|string $ability, mixed $user = null)
 * @method $this withCan(UnitEnum|string|list<UnitEnum|string> $abilities, mixed $user = null)
 * @method $this fetchUsing(mixed ...$fetchUsing)
 * @method $this useWritePdo()
 *
 * @mixin QueryBuilder<int, TModel>
 */
class Builder implements BuilderContract
{
    /**
     * @use BuildsQueries<int, TModel, Collection<int, TModel>>
     * @use QueriesRelationships<TModel>
     */
    use BuildsQueries, ForwardsCalls, QueriesRelationships {
        BuildsQueries::sole as baseSole;
    }

    /**
     * The base query builder instance.
     */
    protected QueryBuilder $query;

    /**
     * The model being queried.
     *
     * @var TModel
     */
    protected Model $model;

    /**
     * The attributes that should be added to new models created by this builder.
     *
     * @var array<array-key, mixed>
     */
    public array $pendingAttributes = [];

    /**
     * The relationships that should be eager loaded.
     *
     * @var array<array-key, Closure>
     */
    protected array $eagerLoad = [];

    /**
     * The columns requested for each joined eager load.
     *
     * @var array<string, list<string>>
     */
    private array $joinedRelations = [];

    /**
     * All of the globally registered builder macros.
     *
     * @var array<string, callable>
     */
    protected static array $macros = [];

    /**
     * Whether each builder class creates new model instances with the framework's own method.
     *
     * @var array<class-string, bool>
     */
    protected static array $defaultModelCreation = [];

    /**
     * Whether each model class forwards hydrate calls through the framework's default dispatch.
     *
     * @var array<class-string, bool>
     */
    protected static array $defaultModelHydration = [];

    /** @var array<class-string, bool> */
    private static array $defaultBuilderHydration = [];

    /** @var array<string, bool> */
    private static array $acceptsArrayRows = [];

    /**
     * The methods that should be returned from query builder.
     *
     * @var list<string>
     */
    protected array $passthru = [
        'aggregate',
        'average',
        'avg',
        'count',
        'dd',
        'ddrawsql',
        'doesntexist',
        'doesntexistor',
        'dump',
        'dumprawsql',
        'exists',
        'existsor',
        'explain',
        'getbindings',
        'getcolumns',
        'getconnection',
        'getcountforpagination',
        'getfromalias',
        'getgrammar',
        'getprocessor',
        'getrawbindings',
        'implode',
        'insert',
        'insertgetid',
        'insertorignore',
        'insertorignorereturning',
        'insertreturning',
        'insertusing',
        'insertorignoreusing',
        'max',
        'min',
        'numericaggregate',
        'raw',
        'rawvalue',
        'sum',
        'tosql',
        'torawsql',
        'updateorinsert',
    ];

    /**
     * Applied global scopes.
     *
     * @var array<string, Closure|Scope<TModel>>
     */
    protected array $scopes = [];

    /**
     * Removed global scopes.
     *
     * @var list<string>
     */
    protected array $removedScopes = [];

    /**
     * The callbacks that should be invoked after retrieving data from the database.
     *
     * @var list<Closure>
     */
    protected array $afterQueryCallbacks = [];

    /**
     * The callbacks that should be invoked on clone.
     *
     * @var list<Closure>
     */
    protected array $onCloneCallbacks = [];

    /**
     * Create a new Eloquent query builder instance.
     */
    public function __construct(QueryBuilder $query)
    {
        $this->query = $query;
    }

    /**
     * Create and return an un-saved model instance.
     *
     * @param array<array-key, mixed> $attributes
     * @return TModel
     */
    public function make(array $attributes = []): Model
    {
        return $this->newModelInstance($attributes);
    }

    /**
     * Register a new global scope.
     *
     * @param Closure|Scope<TModel> $scope
     * @return $this
     */
    public function withGlobalScope(string $identifier, Closure|Scope $scope): static
    {
        $this->scopes[$identifier] = $scope;

        // Unlike Laravel, a scope cannot add methods to the builder through an extend() method. Methods
        // for a model's queries belong on its builder class, or in a builder macro.

        return $this;
    }

    /**
     * Remove a registered global scope.
     *
     * Unlike Laravel, a scope object is not accepted: only its class name was read.
     *
     * @param string $scope the scope's class name, or the name it was registered under
     * @return $this
     */
    public function withoutGlobalScope(string $scope): static
    {
        unset($this->scopes[$scope]);

        $this->removedScopes[] = $scope;

        return $this;
    }

    /**
     * Remove all or passed registered global scopes.
     *
     * @param null|array<int, string> $scopes
     * @return $this
     */
    public function withoutGlobalScopes(?array $scopes = null): static
    {
        if (! is_array($scopes)) {
            $scopes = array_keys($this->scopes);
        }

        foreach ($scopes as $scope) {
            // PHP turns a name such as '1' into an integer key.
            $this->withoutGlobalScope((string) $scope);
        }

        return $this;
    }

    /**
     * Remove all global scopes except the given scopes.
     *
     * @param array<int, string> $scopes
     * @return $this
     */
    public function withoutGlobalScopesExcept(array $scopes = []): static
    {
        $this->withoutGlobalScopes(
            array_diff(array_keys($this->scopes), $scopes)
        );

        return $this;
    }

    /**
     * Get an array of global scopes that were removed from the query.
     *
     * @return list<string>
     */
    public function removedScopes(): array
    {
        return $this->removedScopes;
    }

    /**
     * Add a where clause on the primary key to the query.
     *
     * Takes one key or model, a list of keys or models, or a subquery that selects keys.
     *
     * Unlike Laravel, a key is never null or a bool, and a model given in place of its key has one: each
     * ran a query no row can match, and whereKeyNot(null) matched nothing.
     *
     * A value that cannot be a key matches no row on every database: text that is not a whole number for
     * an integer key, and a value the model's isValidUniqueId() rejects for a UUID or ULID key. Sent to
     * the database, PostgreSQL rejects the query and MySQL reads "1abc" as 1.
     *
     * @param iterable<array-key, mixed>|Builder<*>|(Closure(QueryBuilder): mixed)|DateTimeInterface|float|int|Model|QueryBuilder|Relation<*, *, *>|string|Stringable|UnitEnum $id
     * @return $this
     */
    public function whereKey(iterable|Closure|DateTimeInterface|float|int|Model|QueryBuilder|Relation|self|string|Stringable|UnitEnum $id, string $boolean = 'and', bool $not = false): static
    {
        if ($id instanceof Model) {
            $id = $id->getKeyForLookup();
        }

        $key = $this->getQualifiedKeyName();

        if ($id instanceof Closure || $id instanceof QueryBuilder || $id instanceof self || $id instanceof Relation) {
            $this->query->whereIn($key, $id, $boolean, $not);

            return $this;
        }

        $type = $this->model->getKeyType();

        if (in_array($type, ['int', 'integer'], true)) {
            if (is_iterable($id)) {
                $ids = array_filter(Model::normalizeKeyValues($this->normalizeFindIds($id), $type), is_int(...));

                $this->query->whereIntegerInRaw($key, $ids, $boolean, $not);
            } elseif (is_int($id) || is_int($id = Model::normalizeKeyValue($id, $type))) {
                $this->query->whereInteger($key, $not ? '!=' : '=', $id, $boolean);
            } else {
                $this->query->whereIn($key, [], $boolean, $not);
            }

            return $this;
        }

        // A key stored as bytes is found by its bytes, whether the caller holds them or the key's text.
        if (($kind = $this->model::columnMap()?->binary[$this->model->getKeyName()] ?? null) !== null) {
            if (is_iterable($id)) {
                $ids = [];

                foreach ($this->normalizeFindIds($id) as $value) {
                    if (($binding = Model::binaryKeyBinding($value, $kind)) !== null) {
                        $ids[] = $binding;
                    }
                }

                $this->query->whereIn($key, $ids, $boolean, $not);

                return $this;
            }

            if (($binding = Model::binaryKeyBinding($id, $kind)) === null) {
                $this->query->whereIn($key, [], $boolean, $not);

                return $this;
            }

            return $this->where($key, $not ? '!=' : '=', $binding, $boolean);
        }

        $hasFormat = $this->model->usesUniqueIds() && in_array($this->model->getKeyName(), $this->model->uniqueIds(), true);

        if (is_iterable($id)) {
            $ids = Model::normalizeKeyValues($this->normalizeFindIds($id), $type);

            if ($hasFormat) {
                $ids = array_filter($ids, $this->fitsKeyFormat(...));
            }

            $this->query->whereIn($key, $ids, $boolean, $not);

            return $this;
        }

        if ($type === 'string') {
            $id = Model::normalizeKeyValue($id, 'string');
        }

        if ($hasFormat && ! $this->fitsKeyFormat($id)) {
            $this->query->whereIn($key, [], $boolean, $not);

            return $this;
        }

        return $this->where($key, $not ? '!=' : '=', $id, $boolean);
    }

    /**
     * Add a "where not" clause on the primary key to the query.
     *
     * @param iterable<array-key, mixed>|Builder<*>|(Closure(QueryBuilder): mixed)|DateTimeInterface|float|int|Model|QueryBuilder|Relation<*, *, *>|string|Stringable|UnitEnum $id
     * @return $this
     */
    public function whereKeyNot(iterable|Closure|DateTimeInterface|float|int|Model|QueryBuilder|Relation|self|string|Stringable|UnitEnum $id, string $boolean = 'and'): static
    {
        return $this->whereKey($id, $boolean, true);
    }

    /**
     * Add an "or where" clause on the primary key to the query.
     *
     * @param iterable<array-key, mixed>|Builder<*>|(Closure(QueryBuilder): mixed)|DateTimeInterface|float|int|Model|QueryBuilder|Relation<*, *, *>|string|Stringable|UnitEnum $id
     * @return $this
     */
    public function orWhereKey(iterable|Closure|DateTimeInterface|float|int|Model|QueryBuilder|Relation|self|string|Stringable|UnitEnum $id): static
    {
        return $this->whereKey($id, 'or');
    }

    /**
     * Add an "or where not" clause on the primary key to the query.
     *
     * @param iterable<array-key, mixed>|Builder<*>|(Closure(QueryBuilder): mixed)|DateTimeInterface|float|int|Model|QueryBuilder|Relation<*, *, *>|string|Stringable|UnitEnum $id
     * @return $this
     */
    public function orWhereKeyNot(iterable|Closure|DateTimeInterface|float|int|Model|QueryBuilder|Relation|self|string|Stringable|UnitEnum $id): static
    {
        return $this->whereKeyNot($id, 'or');
    }

    /**
     * Determine if a value has the format of the model's unique identifier key.
     *
     * Bytes in a binary parameter are the stored form of a key, which the check of the text form does not cover.
     */
    protected function fitsKeyFormat(mixed $value): bool
    {
        return $value instanceof BinaryParameter || $this->model->isValidUniqueId($value);
    }

    // Unlike Laravel, there is no except(): it is a second name for whereKeyNot(), which takes the same models.

    /**
     * Add a basic where clause to the query.
     *
     * @param array<array-key, mixed>|(Closure(($operator is null ? ($value is null ? static : QueryBuilder) : QueryBuilder)): mixed)|Builder<*>|QueryBuilder|Relation<*, *, *>|Expression|string $column
     * @return $this
     */
    public function where(array|Closure|self|QueryBuilder|Relation|Expression|string $column, mixed $operator = null, mixed $value = null, string $boolean = 'and'): static
    {
        if ($column instanceof Closure && is_null($operator) && is_null($value)) {
            $query = $this->model->newQueryWithoutRelationships();

            if ($this->query->from !== $query->getQuery()->from) {
                $query->getQuery()->copyFromClause($this->query);
            }

            // @phpstan-ignore argument.type (closure receives Builder instance, static type not required)
            $column($query);

            $this->mergeEagerLoads($query->getEagerLoads());

            $this->withoutGlobalScopes(
                $query->removedScopes()
            );
            $this->query->addNestedWhereQuery($query->getQuery(), $boolean);
        } else {
            $this->query->where(...func_get_args());
        }

        return $this;
    }

    // Unlike Laravel, there is no firstWhere(): write where(...)->first().

    /**
     * Add an "or where" clause to the query.
     *
     * A null operator passed as the second of two arguments becomes a comparison with null, which
     * makes a callback a subquery, so the signature leaves both builders open when both are null.
     *
     * @param array<array-key, mixed>|(Closure(($operator is null ? ($value is null ? __benevolent<static|QueryBuilder> : QueryBuilder) : QueryBuilder)): mixed)|Builder<*>|QueryBuilder|Relation<*, *, *>|Expression|string $column
     * @return $this
     */
    public function orWhere(array|Closure|self|QueryBuilder|Relation|Expression|string $column, mixed $operator = null, mixed $value = null): static
    {
        [$value, $operator] = $this->query->prepareValueAndOperator(
            $value,
            $operator,
            func_num_args() === 2
        );

        // @phpstan-ignore argument.type (the argument count determines the callback's builder before forwarding)
        return $this->where($column, $operator, $value, 'or');
    }

    /**
     * Add a basic "where not" clause to the query.
     *
     * @param array<array-key, mixed>|(Closure(($operator is null ? ($value is null ? __benevolent<static|QueryBuilder> : QueryBuilder) : QueryBuilder)): mixed)|Builder<*>|QueryBuilder|Relation<*, *, *>|Expression|string $column
     * @return $this
     */
    public function whereNot(array|Closure|self|QueryBuilder|Relation|Expression|string $column, mixed $operator = null, mixed $value = null, string $boolean = 'and'): static
    {
        if (func_num_args() === 2) {
            [$value, $operator] = [$operator, '='];
        }

        if (is_array($column)) {
            $this->query->whereNot($column, $operator, $value, $boolean);

            return $this;
        }

        // @phpstan-ignore argument.type (the argument count determines the callback's builder before forwarding)
        return $this->where($column, $operator, $value, $boolean . ' not');
    }

    /**
     * Add an "or where not" clause to the query.
     *
     * @param array<array-key, mixed>|(Closure(($operator is null ? ($value is null ? __benevolent<static|QueryBuilder> : QueryBuilder) : QueryBuilder)): mixed)|Builder<*>|QueryBuilder|Relation<*, *, *>|Expression|string $column
     * @return $this
     */
    public function orWhereNot(array|Closure|self|QueryBuilder|Relation|Expression|string $column, mixed $operator = null, mixed $value = null): static
    {
        if (func_num_args() === 2) {
            [$value, $operator] = [$operator, '='];
        }

        // @phpstan-ignore argument.type (the argument count determines the callback's builder before forwarding)
        return $this->whereNot($column, $operator, $value, 'or');
    }

    /**
     * Get the creation time column latest() and oldest() order by when they are given no column.
     *
     * @throws LogicException
     */
    protected function creationTimeColumn(string $method): string
    {
        $column = $this->model->getCreatedAtColumn();

        if ($column === null) {
            // A model that declares its columns has no creation time unless it marks one. Other models
            // keep the old fallback until they declare theirs.
            if ($this->model::declaresColumns()) {
                throw new LogicException(sprintf(
                    '%s() needs a column to order by: [%s] marks no column with #[CreatedAt].',
                    $method,
                    $this->model::class,
                ));
            }

            $column = 'created_at';
        }

        return ! empty($this->query->joins) && empty($this->query->unions) && is_string($this->query->from)
            ? $this->qualifyColumn($column)
            : $column;
    }

    /**
     * Add an "order by" clause for a timestamp to the query.
     *
     * @param null|Closure|Builder<*>|QueryBuilder|Relation<*, *, *>|Expression|string $column
     * @return $this
     */
    public function latest(Closure|self|QueryBuilder|Relation|Expression|string|null $column = null): static
    {
        $column ??= $this->creationTimeColumn(__FUNCTION__);

        $this->query->latest($column);

        return $this;
    }

    /**
     * Add an "order by" clause for a timestamp to the query.
     *
     * @param null|Closure|Builder<*>|QueryBuilder|Relation<*, *, *>|Expression|string $column
     * @return $this
     */
    public function oldest(Closure|self|QueryBuilder|Relation|Expression|string|null $column = null): static
    {
        $column ??= $this->creationTimeColumn(__FUNCTION__);

        $this->query->oldest($column);

        return $this;
    }

    /**
     * Create a collection of models from plain arrays.
     *
     * @param array<int, array<array-key, mixed>|object> $items
     * @return Collection<int, TModel>
     */
    public function hydrate(array $items): Collection
    {
        // Unlike Laravel, the rows are hydrated by default from the query's own model and given the
        // connection's writable name, so no model is built only to hand its settings on. A builder with
        // its own newModelInstance() still has it called.
        if (self::usesDefaultModelCreation()) {
            $instance = $this->model;
            $connection = $this->query->getConnection()->getWritableName();
        } else {
            $instance = $this->newModelInstance();
            $connection = null;
        }

        // Unlike Laravel, we copy ordinary models from one prototype. Models with custom per-instance setup
        // go through newFromBuilder() for every row.
        if (count($items) > 1 && ($models = $instance->newManyFromBuilder($items, $connection)) !== null) {
            return $instance->newCollection($models);
        }

        $models = [];

        foreach ($items as $key => $item) {
            $models[$key] = $instance->newFromBuilder($item, $connection);
        }

        return $instance->newCollection($models);
    }

    /**
     * Insert into the database after merging the model's default attributes, setting timestamps, and casting values.
     *
     * @param array<array-key, mixed> $values
     */
    public function fillAndInsert(array $values): bool
    {
        return $this->insert($this->fillForInsert($values));
    }

    /**
     * Insert (ignoring errors) into the database after merging the model's default attributes, setting timestamps, and casting values.
     *
     * @param array<array-key, mixed> $values
     */
    public function fillAndInsertOrIgnore(array $values): int
    {
        return $this->insertOrIgnore($this->fillForInsert($values));
    }

    /**
     * Insert a record into the database and get its ID after merging the model's default attributes, setting timestamps, and casting values.
     *
     * @param array<array-key, mixed> $values
     */
    public function fillAndInsertGetId(array $values): int|string
    {
        $values = $this->fillForInsert([$values])[0];
        $keyName = $this->model->hasPrimaryKey() ? $this->model->getKeyName() : null;
        // SQLite and MySQL report a rowid or zero for keys assigned by the model.
        $key = $keyName === null || $this->model->getIncrementing() ? null : ($values[$keyName] ?? null);

        if ($key instanceof BinaryParameter) {
            $key = $this->model->newInstance()->setRawAttributes([$keyName => $key->value])->getKey();
        }

        if (is_int($key) || is_string($key)) {
            $this->insert([$values]);

            return $key;
        }

        return $this->insertGetId($values, $keyName);
    }

    /**
     * Enrich the given values by merging in the model's default attributes, adding timestamps, and casting values.
     *
     * @param array<array-key, mixed> $values
     * @return array<($values is array<int, mixed> ? int : ($values is array<array<mixed>> ? array-key : int)), array<array-key, mixed>>
     */
    public function fillForInsert(array $values): array
    {
        if (empty($values)) {
            return [];
        }

        if (! is_array(array_first($values))) {
            $values = [$values];
        }

        $this->model::unguarded(function () use (&$values) {
            foreach ($values as $key => $rowValues) {
                $model = $this->newModelInstance($rowValues);
                $model->setUniqueIds();

                $values[$key] = $model->prepareBinaryAttributesForDatabase($model->getAttributes());
            }
        });

        return $this->addTimestampsToUpsertValues($values);
    }

    /**
     * Create a collection of models from a raw query.
     *
     * @param array<array-key, mixed> $bindings
     * @return Collection<int, TModel>
     */
    public function fromQuery(string $query, array $bindings = []): Collection
    {
        return $this->hydrate(
            $this->query->getConnection()->select($query, $bindings)
        );
    }

    /**
     * Find a model by its primary key.
     *
     * Unlike Laravel, this takes one key, which is never null or a bool. A list of keys goes to findMany().
     *
     * @param array<array-key, Expression|string>|string $columns
     * @return null|TModel
     */
    public function find(DateTimeInterface|Model|Stringable|UnitEnum|float|int|string $id, array|string $columns = ['*']): ?Model
    {
        Model::ensureSingleKey($id);

        return $this->whereKey($id)->first($columns);
    }

    // Unlike Laravel, there is no findSole(): it is whereKey($id)->sole().

    /**
     * Find multiple models by their primary keys.
     *
     * Unlike Laravel, the list is any iterable of keys and models, not an Arrayable: a model, a request and
     * many other classes are Arrayable without being lists.
     *
     * @param iterable<array-key, mixed> $ids
     * @param array<array-key, Expression|string>|string $columns
     * @return Collection<int, TModel>
     */
    public function findMany(iterable $ids, array|string $columns = ['*']): Collection
    {
        $ids = is_array($ids) ? $ids : iterator_to_array($ids, false);

        if ($ids === []) {
            return $this->model->newCollection();
        }

        return $this->whereKey($ids)->get($columns);
    }

    /**
     * Find a model by its primary key or throw an exception.
     *
     * @param array<array-key, Expression|string>|string $columns
     * @return TModel
     *
     * @throws ModelNotFoundException<TModel>
     */
    public function findOrFail(DateTimeInterface|Model|Stringable|UnitEnum|float|int|string $id, array|string $columns = ['*']): Model
    {
        return $this->find($id, $columns)
            ?? throw (new ModelNotFoundException)->setModel($this->model::class, $id instanceof Model ? $id->getKey() : $id);
    }

    /**
     * Find multiple models by their primary keys or throw an exception naming the missing keys.
     *
     * @param iterable<array-key, mixed> $ids
     * @param array<array-key, Expression|string>|string $columns
     * @return Collection<int, TModel>
     *
     * @throws ModelNotFoundException<TModel>
     */
    public function findManyOrFail(iterable $ids, array|string $columns = ['*']): Collection
    {
        // findMany() and the comparison below both read the IDs, which a generator produces only once.
        $ids = $this->normalizeFindIds($ids);

        $result = $this->findMany($ids, $columns);

        if (($missing = $result->missingKeys($ids, forDatabase: true)) !== []) {
            throw (new ModelNotFoundException)->setModel($this->model::class, $missing);
        }

        return $result;
    }

    // Unlike Laravel, there is no findOrNew() or findOr(): write find($id) ?? ..., which the analyzer narrows.

    /**
     * Get the keys that a list of keys and models stands for.
     *
     * Unlike Laravel, a null or a bool in the list is rejected, as it is for a single key: an integer
     * key lookup dropped a null without a word and read false as the key 0.
     *
     * @internal
     *
     * @param iterable<array-key, mixed> $ids
     * @return array<array-key, mixed>
     *
     * @throws InvalidArgumentException
     */
    public function normalizeFindIds(iterable $ids): array
    {
        $ids = is_array($ids) ? $ids : iterator_to_array($ids, false);

        foreach ($ids as $index => $id) {
            if ($id === null || is_bool($id)) {
                throw new InvalidArgumentException('A list of keys cannot contain null or a bool.');
            }

            if (is_object($id)) {
                $ids[$index] = enum_value($id instanceof Model ? $id->getKeyForLookup() : $id);
            }
        }

        return $ids;
    }

    /**
     * Get the first record matching the attributes or instantiate it.
     *
     * @param array<array-key, mixed> $attributes
     * @param array<array-key, mixed>|(Closure(): array<array-key, mixed>) $values
     * @return TModel
     */
    public function firstOrNew(array $attributes = [], Closure|array $values = []): Model
    {
        if (! is_null($instance = $this->where($attributes)->first())) {
            return $instance;
        }

        return $this->newModelInstance(array_replace($attributes, value($values)));
    }

    /**
     * Get the first record matching the attributes. If the record is not found, create it.
     *
     * @param array<array-key, mixed> $attributes
     * @param array<array-key, mixed>|(Closure(): array<array-key, mixed>) $values
     * @return TModel
     */
    public function firstOrCreate(array $attributes = [], Closure|array $values = []): Model
    {
        $this->ensureCanCreateOrFirst();

        if (! is_null($instance = (clone $this)->where($attributes)->first())) {
            return $instance;
        }

        return $this->createOrFirst($attributes, $values);
    }

    /**
     * Get the first record matching the attributes. If the record is not found, create it. Allow mass-assignment.
     *
     * @param array<array-key, mixed> $attributes
     * @param array<array-key, mixed>|(Closure(): array<array-key, mixed>) $values
     * @return TModel
     */
    public function forceFirstOrCreate(array $attributes = [], Closure|array $values = []): Model
    {
        $this->ensureCanCreateOrFirst();

        if (! is_null($instance = (clone $this)->where($attributes)->first())) {
            return $instance;
        }

        return $this->forceCreateOrFirst($attributes, $values);
    }

    /**
     * Attempt to create the record. If a unique constraint violation occurs, attempt to find the matching record.
     *
     * @param array<array-key, mixed> $attributes
     * @param array<array-key, mixed>|(Closure(): array<array-key, mixed>) $values
     * @return TModel
     *
     * @throws UniqueConstraintViolationException
     */
    public function createOrFirst(array $attributes = [], Closure|array $values = []): Model
    {
        $this->ensureCanCreateOrFirst();

        try {
            return $this->withSavepointIfNeeded(fn () => $this->create(array_replace($attributes, value($values))));
        } catch (UniqueConstraintViolationException $e) {
            return $this->useWritePdo()->where($attributes)->first() ?? throw $e;
        }
    }

    /**
     * Attempt to create the record. If a unique constraint violation occurs, attempt to find the matching record. Allow mass-assignment.
     *
     * @param array<array-key, mixed> $attributes
     * @param array<array-key, mixed>|(Closure(): array<array-key, mixed>) $values
     * @return TModel
     *
     * @throws UniqueConstraintViolationException
     */
    public function forceCreateOrFirst(array $attributes = [], Closure|array $values = []): Model
    {
        $this->ensureCanCreateOrFirst();

        try {
            return $this->withSavepointIfNeeded(fn () => $this->forceCreate(array_replace($attributes, value($values))));
        } catch (UniqueConstraintViolationException $e) {
            return $this->useWritePdo()->where($attributes)->first() ?? throw $e;
        }
    }

    /**
     * Validate first-or-create and create-or-first operations, including relationship calls.
     *
     * Helpers delegate to each other, so this may run more than once per operation; keep overrides side-effect-free.
     */
    public function ensureCanCreateOrFirst(): void
    {
    }

    /**
     * Create or update a record matching the attributes, and fill it with values.
     *
     * @param array<array-key, mixed> $attributes
     * @param array<array-key, mixed>|(Closure(): array<array-key, mixed>) $values
     * @return TModel
     */
    public function updateOrCreate(array $attributes, Closure|array $values = []): Model
    {
        return tap($this->firstOrCreate($attributes, $values), function ($instance) use ($values) {
            if (! $instance->wasRecentlyCreated) {
                $instance->fill(value($values))->save();
            }
        });
    }

    /**
     * Create or update a record matching the attributes, and fill it with values. Allow mass-assignment.
     *
     * @param array<array-key, mixed> $attributes
     * @param array<array-key, mixed>|(Closure(): array<array-key, mixed>) $values
     * @return TModel
     */
    public function forceUpdateOrCreate(array $attributes, Closure|array $values = []): Model
    {
        return tap($this->forceFirstOrCreate($attributes, $values), function ($instance) use ($values) {
            if (! $instance->wasRecentlyCreated) {
                $instance->forceFill(value($values))->save();
            }
        });
    }

    // Unlike Laravel, there is no incrementOrCreate(): write firstOrCreate() and increment(), or upsert() for one query.

    /**
     * Execute the query and get the first result or throw an exception.
     *
     * @param array<array-key, Expression|string>|string $columns
     * @return TModel
     *
     * @throws ModelNotFoundException<TModel>
     */
    public function firstOrFail(array|string $columns = ['*']): Model
    {
        if (! is_null($model = $this->first($columns))) {
            return $model;
        }

        throw (new ModelNotFoundException)->setModel($this->model::class);
    }

    // Unlike Laravel, there is no firstOr(): write first() ?? ..., which the analyzer narrows.

    /**
     * Execute the query and get the first result if it's the sole matching record.
     *
     * @param array<array-key, Expression|string>|string $columns
     * @return TModel
     *
     * @throws ModelNotFoundException<TModel>
     * @throws MultipleRecordsFoundException
     */
    public function sole(array|string $columns = ['*']): Model
    {
        try {
            return $this->baseSole($columns);
        } catch (RecordsNotFoundException) {
            throw (new ModelNotFoundException)->setModel($this->model::class);
        }
    }

    /**
     * Get a single column's value from the first result of a query.
     */
    public function value(Expression|string $column): mixed
    {
        if ($result = $this->first([$column])) {
            return $this->getValueFromModel($result, $column);
        }

        return null;
    }

    /**
     * Get a single column's value from the first result of a query if it's the sole matching record.
     *
     * @throws ModelNotFoundException<TModel>
     * @throws MultipleRecordsFoundException
     */
    public function soleValue(Expression|string $column): mixed
    {
        return $this->getValueFromModel($this->sole([$column]), $column);
    }

    /**
     * Get a single column's value from the first result of the query or throw an exception.
     *
     * @throws ModelNotFoundException<TModel>
     */
    public function valueOrFail(Expression|string $column): mixed
    {
        return $this->getValueFromModel($this->firstOrFail([$column]), $column);
    }

    /**
     * Get the selected value through the model's attribute accessors.
     */
    protected function getValueFromModel(Model $model, Expression|string $column): mixed
    {
        // The returned field name accounts for aliases and driver-specific names
        // for unaliased expressions without interpreting their SQL.
        $column = $column instanceof Expression
            ? (string) array_key_first($model->getAttributes())
            : Str::afterLast($column, '.');

        return $model->{$column};
    }

    /**
     * Read the results of this query as serialized arrays.
     */
    public function asArray(): ArrayReader
    {
        return new ArrayReader(clone $this);
    }

    /**
     * Execute the query as a "select" statement.
     *
     * @param array<array-key, Expression|string>|string $columns
     * @phpstan-return Collection<int, TModel>
     */
    public function get(array|string $columns = ['*']): BaseCollection
    {
        return $this->getAfterScopes($this->applyScopes(), $columns);
    }

    /**
     * Fetch models from the scoped query and run the original builder's callbacks.
     *
     * @param self<TModel> $builder
     * @param array<array-key, Expression|string>|string $columns
     * @return Collection<int, TModel>
     */
    private function getAfterScopes(self $builder, array|string $columns): BaseCollection
    {
        // Joining before an offset can look up related rows for every skipped parent.
        if ($builder->joinedRelations !== [] && ! $builder->query->offset
            && $builder->canReadAttributeRows() && JoinedRelationLoader::supportsQuery($builder)
        ) {
            $models = $builder->getJoinedModels($columns);
        } elseif (count($models = $builder->getModels($columns)) > 0) {
            $models = $builder->eagerLoadRelations($models);
        }

        return $this->applyAfterQueryCallbacks(
            $builder->getModel()->newCollection($models)
        );
    }

    /**
     * Read chunks for array conversion while paging by the number of rows fetched.
     *
     * @internal
     *
     * @param callable(ArrayBatch|BaseCollection<int, TModel>, int): mixed $callback
     */
    public function chunkForArrayReader(int $count, callable $callback): bool
    {
        return $this->chunkUsing($count, $callback, static fn (self $query) => $query->getForArrayReader());
    }

    /**
     * Fetch a batch of attributes, keeping models when the query or its results need them.
     *
     * @internal
     *
     * @param array<array-key, Expression|string>|string $columns
     * @return ArrayBatch|BaseCollection<int, TModel>
     */
    public function getForArrayReader(array|string $columns = ['*']): ArrayBatch|BaseCollection
    {
        $builder = $this->applyScopes();

        if ($this->afterQueryCallbacks !== [] || $builder->afterQueryCallbacks !== []
            || $builder->joinedRelations !== [] || ! $builder->canReadAttributeRows()) {
            return $this->getAfterScopes($builder, $columns);
        }

        $rows = $builder->query->getForModels($builder->columnsForModels($columns));
        // @phpstan-ignore argument.type (canReadAttributeRows() means the parent query fetches associative arrays)
        $batch = $rows === [] ? null : $builder->model->newArrayBatch($rows, $builder->query->getConnection()->getWritableName());

        if ($batch === null) {
            $models = $builder->hydrate($rows)->all();

            if ($models !== []) {
                $models = $builder->eagerLoadRelations($models);
            }
        } else {
            $models = $builder->loadArrayRelations($batch);

            if ($models === null) {
                return $batch;
            }
        }

        return $this->applyAfterQueryCallbacks($builder->model->newCollection($models));
    }

    /**
     * Load in declaration order so a constraint can depend on an earlier query.
     *
     * @return null|array<int, TModel> models if a relation required hydration
     */
    private function loadArrayRelations(ArrayBatch $batch): ?array
    {
        $models = null;

        foreach ($this->eagerLoad as $name => $constraints) {
            $name = (string) $name;

            if (str_contains($name, '.')) {
                continue;
            }

            if ($models !== null) {
                $models = $this->eagerLoadRelation($models, $name, $constraints);

                continue;
            }

            $relation = $this->getRelation($name);

            if ($relation::class === BelongsTo::class && ($keys = $relation->constrainArrayBatch($batch)) !== null) {
                $constraints($relation);
                $batch->relations[$name] = $relation->matchArrayKeys($keys);

                continue;
            }

            // Resume from this relation with the instance already built. Calling its relation method again could issue queries twice.
            $models = $this->hydrate($batch->rows)->all();

            foreach ($batch->relations as $loaded => $matches) {
                foreach ($models as $index => $model) {
                    $model->setRelation((string) $loaded, $matches[$index]);
                }
            }

            $relation->addEagerConstraints($models);
            $constraints($relation);

            $models = $relation->match($relation->initRelation($models, $name), $relation->getEager(), $name);
        }

        return $models;
    }

    /**
     * Get the hydrated models without eager loading.
     *
     * @param array<array-key, Expression|string>|string $columns
     * @return array<int, TModel>
     */
    public function getModels(array|string $columns = ['*']): array
    {
        $columns = $this->columnsForModels($columns);

        if ($this->query::class === QueryBuilder::class && $this->canHydrateArrayRows()) {
            return $this->hydrate($this->query->getForModels($columns))->all();
        }

        $items = $this->query->get($columns)->all();

        // Unlike Laravel, the rows are hydrated on this builder: the model would forward the call to a
        // new builder and base query made only for that. A model that declares hydrate() or overrides
        // __call() is still asked. So is the model of a builder with its own newModelInstance() when
        // the query has pending attributes: on this builder that method would fill them into a model,
        // which a new builder never does.
        return (! self::usesDefaultModelHydration($this->model::class)
            || ($this->pendingAttributes !== [] && ! self::usesDefaultModelCreation())
            ? $this->model->hydrate($items)
            : $this->hydrate($items))->all();
    }

    /**
     * Get the columns to select for rows that become models.
     *
     * @template TColumns of array<array-key, Expression|string>|Expression|string
     *
     * @param TColumns $columns
     * @return list<string>|TColumns
     */
    protected function columnsForModels(Expression|array|string $columns): Expression|array|string
    {
        // Unlike Laravel, a joined query that names no columns selects the model's table. With every
        // table selected, a joined column replaces the model's column of the same name, its key
        // included, and a save then writes another row.
        return $this->query->joins && $this->query->columns === null && ($columns === ['*'] || $columns === '*')
            ? [$this->query->getDefaultSelectColumn()]
            : $columns;
    }

    /**
     * Determine whether the standard query and model hydration paths are in use.
     */
    private function canReadAttributeRows(): bool
    {
        return static::class === self::class && $this->query->supportsAttributeRows() && $this->canHydrateArrayRows();
    }

    /**
     * Load joins on a copy so counts, writes and later reads use the original query.
     *
     * @param array<array-key, Expression|string>|string $columns
     * @return array<int, TModel>
     */
    private function getJoinedModels(array|string $columns): array
    {
        $query = clone $this->query;
        $query->columns ??= (array) $columns;
        $loaders = [];

        foreach ($this->joinedRelations as $name => $selection) {
            $relation = $this->getRelation($name);
            $loader = new JoinedRelationLoader($relation, $name, $selection);

            if ($relation->getQuery()->canReadAttributeRows()) {
                ($this->eagerLoad[$name])($relation);
                $loader->join($query, count($loaders));
            }

            $loaders[$name] = $loader;
        }

        $rows = $query->getForModels();

        if ($rows === []) {
            return [];
        }

        foreach ($loaders as $loader) {
            // @phpstan-ignore argument.type (canReadAttributeRows() means the parent query fetches associative arrays)
            $loader->extract($rows);
        }

        $models = $this->hydrate($rows)->all();

        foreach ($this->eagerLoad as $name => $constraints) {
            $name = (string) $name;

            if (isset($loaders[$name])) {
                $models = $loaders[$name]->match($models, $constraints);
            } elseif (! str_contains($name, '.')) {
                $models = $this->eagerLoadRelation($models, $name, $constraints);
            }
        }

        return $models;
    }

    /**
     * Determine whether the framework handles every step that receives the raw rows.
     */
    private function canHydrateArrayRows(): bool
    {
        // A custom factory can substitute a different model for hydration.
        $defaultBuilder = self::$defaultBuilderHydration[static::class] ??= self::usesDefaultModelCreation()
            && (new ReflectionMethod(static::class, 'hydrate'))->class === self::class;

        if (! $defaultBuilder) {
            return false;
        }

        $class = $this->model::class;

        return self::$acceptsArrayRows[$class] ??= self::usesDefaultModelHydration($class)
            && (new ReflectionMethod($class, 'newFromBuilder'))->class === Model::class
            && (new ReflectionMethod($class, 'newManyFromBuilder'))->class === Model::class;
    }

    /**
     * Determine whether this builder class creates new model instances with the framework's own method.
     */
    private static function usesDefaultModelCreation(): bool
    {
        return static::$defaultModelCreation[static::class] ??= (new ReflectionMethod(static::class, 'newModelInstance'))->class === self::class;
    }

    /**
     * Determine whether the model class forwards hydrate calls through the framework's default dispatch.
     *
     * @param class-string<Model> $modelClass
     */
    private static function usesDefaultModelHydration(string $modelClass): bool
    {
        return static::$defaultModelHydration[$modelClass] ??= ! method_exists($modelClass, 'hydrate')
            && (new ReflectionMethod($modelClass, '__call'))->class === Model::class;
    }

    /**
     * Eager load the relationships for the models.
     *
     * @template TKey of array-key
     *
     * @param array<TKey, TModel> $models
     * @return array<TKey, TModel>
     */
    public function eagerLoadRelations(array $models): array
    {
        foreach ($this->eagerLoad as $name => $constraints) {
            $name = (string) $name;

            // For nested eager loads we'll skip loading them here and they will be set as an
            // eager load on the query to retrieve the relation so that they will be eager
            // loaded on that query, because that is where they get hydrated as models.
            if (! str_contains($name, '.')) {
                $models = $this->eagerLoadRelation($models, $name, $constraints);
            }
        }

        return $models;
    }

    /**
     * Eagerly load the relationship on a set of models.
     *
     * @template TKey of array-key
     *
     * @param array<TKey, TModel> $models
     * @return array<TKey, TModel>
     */
    protected function eagerLoadRelation(array $models, string $name, Closure $constraints): array
    {
        // First we will "back up" the existing where conditions on the query so we can
        // add our eager constraints. Then we will merge the wheres that were on the
        // query back to it in order that any where conditions might be specified.
        $relation = $this->getRelation($name);

        $relation->addEagerConstraints($models);

        $constraints($relation);

        // Once we have the results, we just match those back up to their parent models
        // using the relationship instance. Then we just return the finished arrays
        // of models which have been eagerly hydrated and are readied for return.
        return $relation->match(
            $relation->initRelation($models, $name),
            $relation->getEager(),
            $name
        );
    }

    /**
     * Get the relation instance for the given relation name.
     *
     * @return Relation<Model, TModel, *>
     */
    public function getRelation(string $name): Relation
    {
        // We want to do a relationship query without any constraints so that we will
        // not have to remove these where clauses manually which gets really hacky
        // and error prone. We don't want constraints because we add eager ones.
        $model = $this->getModel()->newInstance();

        $relation = Relation::noConstraintsForRelation(function () use ($model, $name): Relation {
            try {
                return $model->{$name}();
            } catch (BadMethodCallException) {
                throw RelationNotFoundException::make($this->getModel(), $name);
            }
        }, $model);

        $nested = $this->relationsNestedUnder($name);

        // If there are nested relationships set on the query, we will put those onto
        // the query instances so that they can be handled after this relationship
        // is loaded. In this way they will all trickle down as they are loaded.
        if (count($nested) > 0) {
            $relation->getQuery()->with($nested);
        }

        return $relation;
    }

    /**
     * Get the deeply nested relations for a given top-level relation.
     *
     * @return array<array-key, Closure>
     */
    protected function relationsNestedUnder(string $relation): array
    {
        $nested = [];

        // We are basically looking for any relationships that are nested deeper than
        // the given top-level relationship. We will just check for any relations
        // that start with the given top relations and adds them to our arrays.
        foreach ($this->eagerLoad as $name => $constraints) {
            $name = (string) $name;

            if ($this->isNestedUnder($relation, $name)) {
                $nested[substr($name, strlen($relation . '.'))] = $constraints;
            }
        }

        return $nested;
    }

    /**
     * Determine if the relationship is nested.
     */
    protected function isNestedUnder(string $relation, string $name): bool
    {
        return str_contains($name, '.') && str_starts_with($name, $relation . '.');
    }

    /**
     * Register a closure to be invoked after the query is executed.
     *
     * @return $this
     */
    public function afterQuery(Closure $callback): static
    {
        $this->afterQueryCallbacks[] = $callback;

        return $this;
    }

    /**
     * Invoke the "after query" modification callbacks.
     *
     * A callback that replaces the collection type owns the resulting type change.
     *
     * @template TCollection of BaseCollection
     *
     * @param TCollection $result
     * @return TCollection
     */
    public function applyAfterQueryCallbacks(BaseCollection $result): BaseCollection
    {
        foreach ($this->afterQueryCallbacks as $afterQueryCallback) {
            $result = $afterQueryCallback($result) ?: $result;
        }

        return $result;
    }

    /**
     * Get a lazy collection for the given query.
     *
     * @return LazyCollection<int, TModel>
     */
    public function cursor(): LazyCollection
    {
        $builder = $this->applyScopes();
        // Scopes can replace the model when adding query-time casts.
        $instance = $builder->newModelInstance();
        $query = $builder->query;

        // The base cursor() selects every table, and takes no columns. A copy keeps this builder as it was.
        if (($columns = $builder->columnsForModels(['*'])) !== ['*']) {
            $query = (clone $query)->select($columns);
        }

        $records = $query->cursor();

        // Unlike Laravel, one generator hydrates and filters each row instead of chaining map() and reject().
        return new LazyCollection(function () use ($records, $instance) {
            $direct = null;

            foreach ($records as $key => $record) {
                $model = $instance->newFromBuilder($record);

                // Callbacks can change between rows.
                if ($direct && $this->afterQueryCallbacks === []) {
                    yield $key => $model;

                    continue;
                }

                $collection = $instance->newCollection([$model]);
                $direct ??= static::class === self::class && $collection::class === Collection::class
                    && (new ReflectionMethod($instance, 'newCollection'))->class === Model::class;

                $model = $this->applyAfterQueryCallbacks($collection)->first();

                if ($model !== null) {
                    yield $key => $model;
                }
            }
        });
    }

    /**
     * Add a generic "order by" clause if the query doesn't already have one.
     */
    protected function enforceOrderBy(): void
    {
        // A union's outer order uses the selected key output. Qualify its source
        // so a joined table's ID cannot match first.
        if (empty($this->query->unions ? $this->query->unionOrders : $this->query->orders)) {
            $key = $this->getQualifiedKeyName();

            $this->orderBy($this->query->unions ? $this->query->getKeysetOutputColumn($key) : $key, SortDirection::Ascending);
        }
    }

    /**
     * Get a collection with the values of a given column.
     *
     * @return BaseCollection<array-key, mixed>
     */
    public function pluck(Expression|string $column, ?string $key = null): BaseCollection
    {
        $builder = $this->applyScopes();
        $model = $builder->getModel();

        if ($column instanceof Expression) {
            // Casts and accessors use the returned field name, which cannot be
            // recovered from the values alone or reliably inferred from raw SQL.
            [$results, $column] = $builder->query->pluckWithColumn($column, $key);
        } else {
            $results = $builder->query->pluck($column, $key);

            $column = $builder->getModelAttributeName($model, $column);
        }

        // If the model has a mutator for the requested column, we will spin through
        // the results and mutate the values so that the mutated version of these
        // columns are returned as you would expect from these Eloquent models.
        if (is_null($column) || (! $model->hasAnyGetMutator($column)
            && ! $model->hasCast($column)
            && ! in_array($column, $model->getDates(), true))) {
            return $this->applyAfterQueryCallbacks($results);
        }

        return $this->applyAfterQueryCallbacks(
            $results->map(function ($value) use ($column, $model) {
                return $model->newFromBuilder([$column => $value])->{$column};
            })
        );
    }

    /**
     * Get an array of primary keys from the query result.
     *
     * @return array<int, array-key>
     */
    public function modelKeys(): array
    {
        return $this->pluck($this->getQualifiedKeyName())->all();
    }

    /**
     * Paginate the given query.
     *
     * @param null|(Closure(int): ?int)|int $perPage
     * @param array<array-key, Expression|string>|string $columns
     * @param null|(Closure(): ?int)|int $total
     * @return LengthAwarePaginator<int, TModel, Collection<int, TModel>>
     *
     * @throws InvalidArgumentException
     */
    public function paginate(Closure|int|null $perPage = null, array|string $columns = ['*'], string $pageName = 'page', ?int $page = null, Closure|int|null $total = null): LengthAwarePaginator
    {
        $page = $page ?? Paginator::resolveCurrentPage($pageName);

        $total = value($total) ?? $this->toBase()->getCountForPagination();

        $perPage = value($perPage, $total) ?: $this->model->getPerPage();

        $results = $total
            ? $this->forPage($page, $perPage)->get($columns)
            : $this->model->newCollection();

        return $this->paginator($results, $total, $perPage, $page, [
            'path' => Paginator::resolveCurrentPath(),
            'pageName' => $pageName,
        ]);
    }

    /**
     * Paginate the given query into a simple paginator.
     *
     * @param array<array-key, Expression|string>|string $columns
     * @return Paginator<int, TModel, Collection<int, TModel>>
     */
    public function simplePaginate(?int $perPage = null, array|string $columns = ['*'], string $pageName = 'page', ?int $page = null): Paginator
    {
        $page = $page ?? Paginator::resolveCurrentPage($pageName);

        $perPage = $perPage ?: $this->model->getPerPage();

        // Next we will set the limit and offset for this query so that when we get the
        // results we get the proper section of results. Then, we'll create the full
        // paginator instances for these results with the given page and per page.
        $this->offset(($page - 1) * $perPage)->limit($perPage + 1);

        return $this->simplePaginator($this->get($columns), $perPage, $page, [
            'path' => Paginator::resolveCurrentPath(),
            'pageName' => $pageName,
        ]);
    }

    /**
     * Paginate the given query into a cursor paginator.
     *
     * @param array<array-key, Expression|string>|string $columns
     * @return CursorPaginator<int, TModel, Collection<int, TModel>>
     */
    public function cursorPaginate(?int $perPage = null, array|string $columns = ['*'], string $cursorName = 'cursor', Cursor|string|null $cursor = null): CursorPaginator
    {
        $perPage = $perPage ?: $this->model->getPerPage();

        return $this->paginateUsingCursor($perPage, $columns, $cursorName, $cursor);
    }

    /**
     * Ensure the proper order by required for cursor pagination.
     *
     * @return BaseCollection<int, array{column: string, direction: string, ...}>
     */
    protected function ensureOrderForCursorPagination(bool $shouldReverse = false): BaseCollection
    {
        $this->enforceOrderBy();

        return $this->cursorOrders($this->query, $shouldReverse);
    }

    /**
     * Get the builder that owns cursor binding and page execution.
     */
    protected function getBuilderForCursorPage(): static
    {
        $builder = $this->applyScopes();

        // Scope-added casts must encode the cursor and hydrate the page together.
        // Avoid a second scope pass in get(), preserving its original callback ownership.
        $builder->scopes = [];
        $builder->afterQueryCallbacks = $this->afterQueryCallbacks;

        return $builder;
    }

    /**
     * Get a cursor parameter for database binding.
     */
    protected function getCursorParameterBinding(Cursor $cursor, string $parameter): mixed
    {
        // Reverse the cast that produced the readable cursor, preserving qualified pivot casts.
        $key = $this->getPagingAttribute($this->model, $parameter);

        return $this->model->encodeBinaryAttributeForDatabase($key, $cursor->parameter($parameter));
    }

    /**
     * Save a new model and return the instance.
     *
     * @param array<array-key, mixed> $attributes
     * @return TModel
     */
    public function create(array $attributes = []): Model
    {
        return tap($this->newModelInstance($attributes), function ($instance) {
            $instance->save();
        });
    }

    /**
     * Save a new model and return the instance. Allow mass-assignment.
     *
     * @param array<array-key, mixed> $attributes
     * @return TModel
     */
    public function forceCreate(array $attributes): Model
    {
        // Only the attributes are assigned unguarded: the save and its listeners run with protection on.
        $instance = $this->model::unguarded(fn () => $this->newModelInstance($attributes));

        $instance->save();

        return $instance;
    }

    /**
     * Update records in the database.
     *
     * @param array<array-key, mixed> $values
     */
    public function update(array $values): int
    {
        $builder = $this->applyScopes()->withoutGlobalScopes();

        return $builder->toBase()->update($builder->addUpdatedAtColumn($values));
    }

    /**
     * Update records in a PostgreSQL database using the update from syntax.
     *
     * @param array<array-key, mixed> $values
     */
    public function updateFrom(array $values): int
    {
        return $this->toBase()->updateFrom($this->addUpdatedAtColumn($values));
    }

    /**
     * Insert new records or update the existing ones.
     *
     * @param array<array-key, mixed> $values
     * @param non-empty-array<int, non-empty-string>|non-empty-string $uniqueBy
     * @param null|array<array-key, mixed> $update
     */
    public function upsert(array $values, array|string $uniqueBy, ?array $update = null): int
    {
        if (empty($values)) {
            return 0;
        }

        if (! is_array(array_first($values))) {
            $values = [$values];
        }

        $update ??= array_map(strval(...), array_keys(array_first($values)));

        return $this->toBase()->upsert(
            $this->addTimestampsToUpsertValues($this->addUniqueIdsToUpsertValues($values)),
            $uniqueBy,
            $this->addUpdatedAtToUpsertColumns($update)
        );
    }

    /**
     * Update the update timestamp of the matching rows.
     *
     * @throws InvalidArgumentException
     * @throws LogicException
     */
    public function touch(): int
    {
        // Unlike Laravel, there is no column argument: it was a second spelling of update(). PHP ignores
        // extra arguments, so an old call would touch the update timestamp instead.
        if (func_num_args() > 0) {
            throw new InvalidArgumentException("touch() takes no arguments. Use update(['column' => now()]).");
        }

        if (! $this->model->hasUpdateTimestamp()) {
            throw new LogicException(sprintf('Cannot touch [%s] models: they have no update timestamp.', $this->model::class));
        }

        // Inside withoutTimestamps() the model keeps its column and the touch is skipped.
        if ($this->model::isIgnoringTimestamps($this->model::class)) {
            return 0;
        }

        $column = $this->model->getUpdatedAtColumn();

        // Global scopes may add joins or alias the table, so qualify against the scoped builder.
        $builder = $this->applyScopes()->withoutGlobalScopes();
        $query = $builder->toBase();

        if (! empty($query->joins)) {
            $column = $builder->qualifyColumn($column);
        }

        return $query->update([$column => $this->model->freshTimestamp()]);
    }

    /**
     * Increment a column's value by a given amount.
     *
     * @param float|int|numeric-string $amount
     * @param array<array-key, mixed> $extra
     */
    public function increment(string $column, float|int|string $amount = 1, array $extra = []): int
    {
        $builder = $this->applyScopes()->withoutGlobalScopes();

        return $builder->toBase()->increment(
            $column,
            $amount,
            $builder->addUpdatedAtColumn($extra)
        );
    }

    /**
     * Decrement a column's value by a given amount.
     *
     * @param float|int|numeric-string $amount
     * @param array<array-key, mixed> $extra
     */
    public function decrement(string $column, float|int|string $amount = 1, array $extra = []): int
    {
        $builder = $this->applyScopes()->withoutGlobalScopes();

        return $builder->toBase()->decrement(
            $column,
            $amount,
            $builder->addUpdatedAtColumn($extra)
        );
    }

    /**
     * Increment the given column's values by the given amounts.
     *
     * @param array<string, float|int|numeric-string> $columns
     * @param array<array-key, mixed> $extra
     */
    public function incrementEach(array $columns, array $extra = []): int
    {
        $builder = $this->applyScopes()->withoutGlobalScopes();

        return $builder->toBase()->incrementEach(
            $columns,
            $builder->addUpdatedAtColumn($extra)
        );
    }

    /**
     * Decrement the given column's values by the given amounts.
     *
     * @param array<string, float|int|numeric-string> $columns
     * @param array<array-key, mixed> $extra
     */
    public function decrementEach(array $columns, array $extra = []): int
    {
        $builder = $this->applyScopes()->withoutGlobalScopes();

        return $builder->toBase()->decrementEach(
            $columns,
            $builder->addUpdatedAtColumn($extra)
        );
    }

    /**
     * Add the "updated at" column to an array of values.
     *
     * @param array<array-key, mixed> $values
     * @return array<array-key, mixed>
     */
    protected function addUpdatedAtColumn(array $values): array
    {
        if (! $this->model->usesTimestamps()
            || is_null($this->model->getUpdatedAtColumn())) {
            return $values;
        }

        $column = $this->model->getUpdatedAtColumn();

        // Scopes may alias the table; writes that retain this qualifier must prepare scopes first.
        $alias = $this->query->getFromAlias();

        // Opaque raw sources cannot safely qualify an automatic timestamp.
        if ($alias === null) {
            return $values;
        }

        $qualifiedColumn = $alias . '.' . $column;

        // Unlike Laravel, the qualified name is looked up as one key: a dotted lookup would
        // read the timestamp out of an array value stored under the table's own name. A
        // timestamp is only worked out when the caller gave none under either name.
        if (! array_key_exists($qualifiedColumn, $values)) {
            if (array_key_exists($column, $values)) {
                $timestamp = $values[$column];
            } else {
                $timestamp = $this->model->freshTimestampString();

                // A model that declares its columns marks this one, and a marked column is always a date
                // stored in the form above, so only a mutator needs the model.
                if (
                    $this->model->hasSetMutator($column)
                    || $this->model->hasAttributeSetMutator($column)
                    || (! $this->model::columnMap() && $this->model->hasCast($column))
                ) {
                    // Unlike Laravel, the mutator or cast is given the date itself, as it is when the model saves.
                    $timestamp = $this->model->newInstance()
                        ->forceFill([$column => $this->model->freshTimestamp()])
                        ->getAttributes()[$column] ?? $timestamp;
                }
            }

            $values[$qualifiedColumn] = $timestamp;
        }

        unset($values[$column]);

        return $values;
    }

    /**
     * Add unique IDs to the inserted values.
     *
     * @template TKey of array-key
     *
     * @param array<TKey, array<array-key, mixed>> $values
     * @return array<TKey, array<array-key, mixed>>
     */
    protected function addUniqueIdsToUpsertValues(array $values): array
    {
        if (! $this->model->usesUniqueIds()) {
            return $values;
        }

        foreach ($this->model->uniqueIds() as $uniqueIdAttribute) {
            foreach ($values as &$row) {
                if (! array_key_exists($uniqueIdAttribute, $row)) {
                    $row = array_replace([$uniqueIdAttribute => $this->model->newUniqueIdFor($uniqueIdAttribute)], $row);
                }
            }
        }

        return $values;
    }

    /**
     * Add timestamps to the inserted values.
     *
     * @template TKey of array-key
     *
     * @param array<TKey, array<array-key, mixed>> $values
     * @return array<TKey, array<array-key, mixed>>
     */
    protected function addTimestampsToUpsertValues(array $values): array
    {
        if (! $this->model->usesTimestamps()) {
            return $values;
        }

        $timestamp = $this->model->freshTimestampString();

        $createdAt = $this->model->getCreatedAtColumn();
        $updatedAt = $this->model->getUpdatedAtColumn();
        $defaults = [];

        // Keep the updated column first and let each row supply its own timestamps.
        foreach ([$updatedAt, $createdAt] as $column) {
            if ($column !== null && $column !== '') {
                $defaults[$column] = $timestamp;
            }
        }

        if ($defaults !== []) {
            foreach ($values as $index => $row) {
                $values[$index] = array_replace($defaults, $row);
            }
        }

        return $values;
    }

    /**
     * Add the "updated at" column to the updated columns.
     *
     * @param array<array-key, mixed> $update
     * @return array<array-key, mixed>
     */
    protected function addUpdatedAtToUpsertColumns(array $update): array
    {
        if (! $this->model->usesTimestamps()) {
            return $update;
        }

        $column = $this->model->getUpdatedAtColumn();

        if (is_null($column)) {
            return $update;
        }

        // Keyed entries assign literal values; only list entries name columns.
        foreach ($update as $key => $value) {
            $name = is_int($key) ? $value : $key;

            if ((is_int($name) ? (string) $name : $name) === $column) {
                return $update;
            }
        }

        $update[] = $column;

        return $update;
    }

    /**
     * Delete records from the database.
     *
     * A model that soft deletes is soft deleted, however the builder was created. Use forceDelete() to
     * remove the rows.
     */
    public function delete(): mixed
    {
        if (! $this->model::isSoftDeletable()) {
            return $this->toBase()->delete();
        }

        $builder = $this->applyScopes()->withoutGlobalScopes();

        return $builder->update([
            $builder->softDeleteColumn() => $this->model->freshTimestampString(),
        ]);
    }

    /**
     * Run the default delete function on the builder.
     *
     * Since we do not apply scopes here, the row will actually be deleted.
     */
    public function forceDelete(): mixed
    {
        return $this->query->delete();
    }

    /**
     * Return a builder carrying any scopes that forceDelete() retains.
     *
     * @internal
     */
    public function applyForceDeleteScopes(): static
    {
        return $this;
    }

    // Hypervel has no onDelete(): delete() soft deletes whenever the model does. A builder class that
    // needs another delete overrides delete().

    /**
     * Include soft deleted models in the results.
     *
     * @return $this
     *
     * @throws LogicException
     */
    public function withTrashed(bool $withTrashed = true): static
    {
        $this->ensureSoftDeletes(__FUNCTION__);

        if (! $withTrashed) {
            return $this->withoutTrashed();
        }

        return $this->withoutGlobalScope(SoftDeletingScope::class);
    }

    /**
     * Exclude soft deleted models from the results.
     *
     * @return $this
     *
     * @throws LogicException
     */
    public function withoutTrashed(): static
    {
        $this->ensureSoftDeletes(__FUNCTION__);

        $this->withoutGlobalScope(SoftDeletingScope::class)->whereNull(
            $this->qualifyColumn($this->model->getQualifiedDeletedAtColumn())
        );

        return $this;
    }

    /**
     * Include only soft deleted models in the results.
     *
     * @return $this
     *
     * @throws LogicException
     */
    public function onlyTrashed(): static
    {
        $this->ensureSoftDeletes(__FUNCTION__);

        $this->withoutGlobalScope(SoftDeletingScope::class)->whereNotNull(
            $this->qualifyColumn($this->model->getQualifiedDeletedAtColumn())
        );

        return $this;
    }

    /**
     * Restore the soft deleted models matching the query.
     *
     * @throws LogicException
     */
    public function restore(): int
    {
        $this->ensureSoftDeletes(__FUNCTION__);

        $builder = $this->withTrashed()->applyScopes()->withoutGlobalScopes();

        return $builder->update([$builder->softDeleteColumn() => null]);
    }

    /**
     * Get the first record matching the attributes or create it, restoring it if it was soft deleted.
     *
     * @param array<string, mixed> $attributes
     * @param array<string, mixed>|(Closure(): array<string, mixed>) $values
     * @return TModel
     *
     * @throws LogicException
     */
    public function restoreOrCreate(array $attributes = [], Closure|array $values = []): Model
    {
        $this->ensureSoftDeletes(__FUNCTION__);

        return tap($this->withTrashed()->firstOrCreate($attributes, $values), function ($instance) {
            // Unlike Laravel, only a trashed row is restored, so a new or live row fires no restore events.
            if ($instance->trashed()) {
                $instance->restore();
            }
        });
    }

    /**
     * Get the first record matching the attributes or create it, restoring it if it was soft deleted. Allow mass-assignment.
     *
     * @param array<string, mixed> $attributes
     * @param array<string, mixed>|(Closure(): array<string, mixed>) $values
     * @return TModel
     *
     * @throws LogicException
     */
    public function forceRestoreOrCreate(array $attributes = [], Closure|array $values = []): Model
    {
        $this->ensureSoftDeletes(__FUNCTION__);

        return tap($this->withTrashed()->forceFirstOrCreate($attributes, $values), function ($instance) {
            if ($instance->trashed()) {
                $instance->restore();
            }
        });
    }

    /**
     * Create a record matching the attributes or get the first one, restoring it if it was soft deleted.
     *
     * @param array<string, mixed> $attributes
     * @param array<string, mixed>|(Closure(): array<string, mixed>) $values
     * @return TModel
     *
     * @throws LogicException
     */
    public function createOrRestore(array $attributes = [], Closure|array $values = []): Model
    {
        $this->ensureSoftDeletes(__FUNCTION__);

        return tap($this->withTrashed()->createOrFirst($attributes, $values), function ($instance) {
            // Unlike Laravel, only a trashed row is restored, so a new or live row fires no restore events.
            if ($instance->trashed()) {
                $instance->restore();
            }
        });
    }

    /**
     * Create a record matching the attributes or get the first one, restoring it if it was soft deleted. Allow mass-assignment.
     *
     * @param array<string, mixed> $attributes
     * @param array<string, mixed>|(Closure(): array<string, mixed>) $values
     * @return TModel
     *
     * @throws LogicException
     */
    public function forceCreateOrRestore(array $attributes = [], Closure|array $values = []): Model
    {
        $this->ensureSoftDeletes(__FUNCTION__);

        return tap($this->withTrashed()->forceCreateOrFirst($attributes, $values), function ($instance) {
            if ($instance->trashed()) {
                $instance->restore();
            }
        });
    }

    /**
     * Get the "deleted at" column to write on a builder whose scopes are already applied.
     */
    protected function softDeleteColumn(): string
    {
        // Scopes may add joins or aliases, so the column is qualified once they are applied.
        if ((array) $this->query->joins !== []) {
            return $this->qualifyColumn($this->model->getQualifiedDeletedAtColumn());
        }

        return $this->model->getDeletedAtColumn();
    }

    /**
     * Ensure the model being queried uses soft deletes.
     *
     * @throws LogicException
     */
    protected function ensureSoftDeletes(string $method): void
    {
        if (! $this->model::isSoftDeletable()) {
            throw new LogicException(sprintf('%s() needs a model that uses soft deletes, and [%s] does not.', $method, $this->model::class));
        }
    }

    /**
     * Determine if the given model has a scope.
     */
    public function hasNamedScope(string $scope): bool
    {
        return isset($this->model) && $this->model->hasNamedScope($scope);
    }

    // Hypervel has no scopes([...]), which names scopes with strings. Call each scope method.

    /**
     * Apply the scopes to the Eloquent builder instance and return it.
     */
    public function applyScopes(): static
    {
        if (! $this->scopes) {
            return $this;
        }

        $builder = clone $this;

        foreach ($this->scopes as $identifier => $scope) {
            if (! isset($builder->scopes[$identifier])) {
                continue;
            }

            $builder->callScope(function (self $builder) use ($scope) {
                // If the scope is a Closure we will just go ahead and call the scope with the
                // builder instance. The "callScope" method will properly group the clauses
                // that are added to this query so "where" clauses maintain proper logic.
                if ($scope instanceof Closure) {
                    $scope($builder);
                }

                // If the scope is a scope object, we will call the apply method on this scope
                // passing in the builder and the model instance. After we run all of these
                // scopes we will return back the builder instance to the outside caller.
                if ($scope instanceof Scope) {
                    $scope->apply($builder, $this->getModel());
                }
            });
        }

        // A replacement sort cannot change the ordering a cursor or ID page compares against.
        $builder->query->restoreKeysetOrdersFrom($this->query);

        return $builder;
    }

    /**
     * Apply a scope callback to the query.
     *
     * Keep existing and callback-added WHERE constraints logically separate
     * so conditions in either group cannot change the meaning of the other,
     * including when later constraints are added.
     *
     * @return $this
     */
    public function applyScopeCallback(callable $scope): static
    {
        $this->callScope($scope);

        return $this;
    }

    /**
     * Apply the given scope on the current builder instance.
     *
     * @param array<array-key, mixed> $parameters
     */
    protected function callScope(callable $scope, array $parameters = []): mixed
    {
        array_unshift($parameters, $this);

        $query = $this->getQuery();

        // We will keep track of how many wheres are on the query before running the
        // scope so that we can properly group the added scope constraints in the
        // query as their own isolated nested where statement and avoid issues.
        $originalWhereCount = count($query->wheres);

        $result = $scope(...$parameters) ?? $this;

        if (count($query->wheres) > $originalWhereCount) {
            $this->addNewWheresWithinGroup($query, $originalWhereCount);
        }

        return $result;
    }

    /**
     * Apply the given named scope on the current builder instance.
     *
     * @param array<array-key, mixed> $parameters
     */
    protected function callNamedScope(string $scope, array $parameters = []): mixed
    {
        return $this->callScope(function (...$parameters) use ($scope) {
            return $this->model->callNamedScope($scope, $parameters);
        }, $parameters);
    }

    /**
     * Nest where conditions by slicing them at the given where count.
     */
    protected function addNewWheresWithinGroup(QueryBuilder $query, int $originalWhereCount): void
    {
        // Here, we totally remove all of the where clauses since we are going to
        // rebuild them as nested queries by slicing the groups of wheres into
        // their own sections. This is to prevent any confusing logic order.
        $allWheres = $query->wheres;

        $query->wheres = [];

        $this->groupWhereSliceForScope($query, $originalWhereCount === 0 ? [] : array_slice($allWheres, 0, $originalWhereCount));
        $this->groupWhereSliceForScope($query, $originalWhereCount === 0 ? $allWheres : array_slice($allWheres, $originalWhereCount));
    }

    /**
     * Slice where conditions at the given offset and add them to the query as a nested condition.
     *
     * @param list<array<string, mixed>> $whereSlice
     */
    protected function groupWhereSliceForScope(QueryBuilder $query, array $whereSlice): void
    {
        if ($whereSlice === []) {
            return;
        }

        // Raw fragments and expressions may contain logical operators the builder cannot inspect,
        // and later constraints must not change a scope's meaning.
        $query->wheres[] = $this->createNestedWhere(
            $whereSlice,
            str_replace(' not', '', $whereSlice[0]['boolean']),
        );
    }

    /**
     * Create a where array with nested where conditions.
     *
     * @param list<array<string, mixed>> $whereSlice
     * @return array{type: 'Nested', query: QueryBuilder, boolean: string}
     */
    protected function createNestedWhere(array $whereSlice, string $boolean = 'and'): array
    {
        $whereGroup = $this->getQuery()->forNestedWhere();

        $whereGroup->wheres = $whereSlice;

        return ['type' => 'Nested', 'query' => $whereGroup, 'boolean' => $boolean];
    }

    /**
     * Specify relationships that should be eager loaded.
     *
     * Unlike Laravel, this takes one relationship name or one array: several names, or a name with its
     * constraint, go in an array.
     *
     * @param array<array-key, array<array-key, mixed>|(callable(Relation<*, *, *>): mixed)|string>|string $relations
     * @return $this
     *
     * @throws InvalidArgumentException
     */
    public function with(array|string $relations): static
    {
        self::ensureOneRelationArgument(func_num_args(), __FUNCTION__);

        $this->mergeEagerLoads($this->parseWithRelations((array) $relations));

        return $this;
    }

    /**
     * Reject relationship names passed as separate arguments, and a name passed beside its constraint.
     *
     * PHP ignores extra arguments, so a second name or a constraint would be dropped without a word.
     *
     * @internal
     *
     * @throws InvalidArgumentException
     */
    public static function ensureOneRelationArgument(int $arguments, string $method): void
    {
        if ($arguments > 1) {
            throw new InvalidArgumentException("{$method}() takes one relationship name or one array. Pass several names, or a name with its constraint, in an array.");
        }
    }

    /**
     * Replace eager loads and discard any join preference for the replaced constraints.
     *
     * @param array<array-key, Closure> $relations
     */
    private function mergeEagerLoads(array $relations): void
    {
        if ($relations === []) {
            return;
        }

        // PHP stores numeric relationship names as integer keys. Merging would renumber them.
        $this->eagerLoad = $this->eagerLoad === [] ? $relations : array_replace($this->eagerLoad, $relations);

        if ($this->joinedRelations !== []) {
            $this->joinedRelations = array_diff_key($this->joinedRelations, $relations);
        }
    }

    /**
     * Prefer a left join for belongs-to relations with explicit columns and unmodified stored keys.
     * The __hypervel_join_ prefix is reserved for the joined columns and tables.
     *
     * @param array<array-key, (Closure(BelongsTo<*, *>): mixed)|string>|string $relations
     * @return $this
     *
     * @throws InvalidArgumentException
     */
    public function withJoined(array|string $relations): static
    {
        self::ensureOneRelationArgument(func_num_args(), __FUNCTION__);

        $eagerLoad = $this->eagerLoad;
        $joinedRelations = $this->joinedRelations;

        foreach ((array) $relations as $key => $value) {
            $specification = is_int($key) ? $value : $key;
            $constraint = is_int($key) ? null : $value;

            if (! is_string($specification) || ($constraint !== null && ! $constraint instanceof Closure)
                || ! preg_match('/^([a-zA-Z_]\w*):([a-zA-Z_]\w*(?:,[a-zA-Z_]\w*)*)$/D', $specification, $matches)
            ) {
                throw new InvalidArgumentException('Specify a belongs-to relationship and its columns, such as "author:id,name".');
            }

            $name = $matches[1];
            $columns = array_values(array_unique(explode(',', $matches[2])));
            $eagerLoad[$name] = static function (BelongsTo $relation) use ($columns, $constraint): void {
                $relation->getQuery()->select($columns);

                if ($constraint !== null) {
                    $constraint($relation);
                }
            };
            $joinedRelations[$name] = $columns;
        }

        $this->eagerLoad = $eagerLoad;
        $this->joinedRelations = $joinedRelations;

        return $this;
    }

    /**
     * Prevent the specified relations from being eager loaded.
     *
     * @param array<int, string>|string $relations
     * @return $this
     *
     * @throws InvalidArgumentException
     */
    public function without(array|string $relations): static
    {
        self::ensureOneRelationArgument(func_num_args(), __FUNCTION__);

        $this->eagerLoad = array_diff_key($this->eagerLoad, array_flip((array) $relations));

        if ($this->joinedRelations !== []) {
            $this->joinedRelations = array_intersect_key($this->joinedRelations, $this->eagerLoad);
        }

        return $this;
    }

    /**
     * Set the relationships that should be eager loaded while removing any previously added eager loading specifications.
     *
     * @param array<array-key, array<array-key, mixed>|(callable(Relation<*, *, *>): mixed)|string>|string $relations
     * @return $this
     */
    public function withOnly(array|string $relations): static
    {
        $this->eagerLoad = [];
        $this->joinedRelations = [];

        return $this->with($relations);
    }

    /**
     * Create a new instance of the model being queried.
     *
     * @param array<array-key, mixed> $attributes
     * @return TModel
     */
    public function newModelInstance(array $attributes = []): Model
    {
        if ($this->pendingAttributes !== []) {
            $attributes = array_replace($this->pendingAttributes, $attributes);
        }

        return $this->model->newInstance($attributes)->setConnection(
            $this->query->getConnection()->getWritableName()
        );
    }

    /**
     * Parse a list of relations into individuals.
     *
     * @param array<array-key, mixed> $relations
     * @return array<array-key, Closure>
     */
    protected function parseWithRelations(array $relations): array
    {
        if ($relations === []) {
            return [];
        }

        $results = [];

        foreach ($this->prepareNestedWithRelationships($relations) as $name => $constraints) {
            // Build parents in place to avoid copying the growing map on each pass.
            // Subclasses can customize expansion even for a single name.
            if (static::class !== self::class) {
                $results = $this->addNestedWiths((string) $name, $results);
            } elseif (is_string($name) && str_contains($name, '.')) {
                self::addParentRelations($name, $results);
            }

            $results[$name] = $constraints;
        }

        return $results;
    }

    /**
     * Prepare nested with relationships.
     *
     * @param array<array-key, mixed> $relations
     * @return array<array-key, Closure>
     */
    protected function prepareNestedWithRelationships(array $relations, string $prefix = ''): array
    {
        $preparedRelationships = [];

        if ($prefix !== '') {
            $prefix .= '.';
        }

        // If any of the relationships are formatted with the [$attribute => array()]
        // syntax, we shall loop over the nested relations and prepend each key of
        // this array while flattening into the traditional dot notation format.
        foreach ($relations as $key => $value) {
            if (! is_array($value)) {
                continue;
            }

            [$attribute, $attributeSelectConstraint] = $this->parseNameAndAttributeSelectionConstraint((string) $key);

            $name = $prefix . $attribute;
            $preparedRelationships[$name] = $attributeSelectConstraint;

            foreach ($this->prepareNestedWithRelationships($value, $name) as $nested => $constraint) {
                $preparedRelationships[$nested] = $constraint;
            }

            unset($relations[$key]);
        }

        // We now know that the remaining relationships are in a dot notation format
        // and may be a string or Closure. We'll loop over them and ensure all of
        // the present Closures are merged + strings are made into constraints.
        foreach ($relations as $key => $value) {
            if (is_numeric($key) && is_string($value)) {
                [$key, $value] = $this->parseNameAndAttributeSelectionConstraint($value);
            }

            // Laravel pairs a relation's first constraint with an empty closure that then runs on every load.
            $name = $prefix . $key;
            $constraints = [$value];

            if (isset($preparedRelationships[$name])) {
                $constraints[] = $preparedRelationships[$name];
            }

            $preparedRelationships[$name] = $this->combineConstraints($constraints);
        }

        return $preparedRelationships;
    }

    /**
     * Combine an array of constraints into a single constraint.
     *
     * @param array<int, callable> $constraints
     */
    protected function combineConstraints(array $constraints): Closure
    {
        return static function ($builder) use ($constraints) {
            foreach ($constraints as $constraint) {
                $builder = $constraint($builder) ?? $builder;
            }

            return $builder;
        };
    }

    /**
     * Parse the attribute select constraints from the name.
     *
     * @return array{string, Closure}
     */
    protected function parseNameAndAttributeSelectionConstraint(string $name): array
    {
        return str_contains($name, ':')
            ? $this->createSelectWithConstraint($name)
            : [$name, static function () {
            }];
    }

    /**
     * Create a constraint to select the given columns for the relation.
     *
     * @return array{string, Closure}
     */
    protected function createSelectWithConstraint(string $name): array
    {
        return [explode(':', $name)[0], static function ($query) use ($name) {
            $query->select(array_map(static function ($column) use ($query) {
                return $query instanceof BelongsToMany
                    || $query instanceof HasOneOrManyThrough
                    || ($query instanceof SupportsPartialRelations && $query->isOneOfMany())
                    ? $query->getRelated()->qualifyColumn($column)
                    : $column;
            }, explode(',', explode(':', $name)[1])));
        }];
    }

    /**
     * Parse the nested relationships in a relation.
     *
     * @param array<array-key, Closure> $results
     * @return array<array-key, Closure>
     */
    protected function addNestedWiths(string $name, array $results): array
    {
        self::addParentRelations($name, $results);
        $results[$name] ??= static function () {
        };

        return $results;
    }

    /**
     * Add missing parents of a dotted relationship without replacing existing constraints.
     *
     * @param array<array-key, Closure> $results
     */
    private static function addParentRelations(string $name, array &$results): void
    {
        $offset = 0;

        while (($dot = strpos($name, '.', $offset)) !== false) {
            $results[substr($name, 0, $dot)] ??= static function () {
            };
            $offset = $dot + 1;
        }
    }

    /**
     * Specify attributes that should be added to any new models created by this builder.
     *
     * The given key / value pairs will also be added as where conditions to the query.
     *
     * @param array<array-key, mixed> $attributes
     * @return $this
     */
    public function withAttributes(array $attributes, bool $asConditions = true): static
    {
        // Unlike Laravel, there is no name-and-value form: withAttributes('status') set the attribute to null.
        if ($asConditions) {
            foreach ($attributes as $column => $value) {
                $this->where($this->qualifyColumn((string) $column), $value);
            }
        }

        $this->pendingAttributes = array_replace($this->pendingAttributes, $attributes);

        return $this;
    }

    /**
     * Apply query-time casts to the model instance.
     *
     * The casts are for values the query computes, such as an aggregate. A column the model declares
     * already has its type, which a cast given here would not change.
     *
     * @param array<array-key, list{string, ...<int|string>}|string|Stringable> $casts
     * @return $this
     *
     * @throws LogicException
     */
    public function withCasts(array $casts): static
    {
        $declared = array_intersect_key($casts, $this->model::columnMap()->kinds ?? []);

        if ($declared !== []) {
            throw new LogicException(sprintf(
                'The column [%s] on [%s] takes its type from the columns class, so withCasts() cannot cast it. Select the value under another name to cast it for one query.',
                array_key_first($declared),
                $this->model::class,
            ));
        }

        $this->model = (clone $this->model)->mergeCasts($casts);

        return $this;
    }

    /**
     * Execute the given Closure within a transaction savepoint if needed.
     *
     * @template TModelValue
     *
     * @param Closure(): TModelValue $scope
     * @return TModelValue
     */
    public function withSavepointIfNeeded(Closure $scope): mixed
    {
        return $this->getQuery()->getConnection()->transactionLevel() > 0
            ? $this->getQuery()->getConnection()->transaction($scope)
            : $scope();
    }

    /**
     * Get the query builder instances that are used in the union of the query.
     *
     * @return BaseCollection<int, QueryBuilder>
     */
    protected function getUnionBuilders(): BaseCollection
    {
        return isset($this->query->unions)
            ? (new BaseCollection($this->query->unions))->pluck('query')
            : new BaseCollection;
    }

    /**
     * Get the underlying query builder instance.
     */
    public function getQuery(): QueryBuilder
    {
        return $this->query;
    }

    /**
     * Set the underlying query builder instance.
     *
     * @return $this
     */
    public function setQuery(QueryBuilder $query): static
    {
        $this->query = $query;

        return $this;
    }

    /**
     * Get a base query builder instance.
     */
    public function toBase(): QueryBuilder
    {
        return $this->applyScopes()->getQuery();
    }

    /**
     * Get the relationships being eagerly loaded.
     *
     * @return array<array-key, Closure>
     */
    public function getEagerLoads(): array
    {
        return $this->eagerLoad;
    }

    /**
     * Set the relationships being eagerly loaded.
     *
     * @param array<array-key, Closure> $eagerLoad
     * @return $this
     */
    public function setEagerLoads(array $eagerLoad): static
    {
        $this->eagerLoad = $eagerLoad;
        $this->joinedRelations = [];

        return $this;
    }

    /**
     * Indicate that the given relationships should not be eagerly loaded.
     *
     * @param array<int, string> $relations
     * @return $this
     */
    public function withoutEagerLoad(array $relations): static
    {
        // Keep the model's other loaded relations without replacing constraints already on the query.
        $this->without($relations);

        $loaded = array_diff(array_keys($this->model->getRelations()), $relations, array_keys($this->eagerLoad));
        $remaining = [];

        foreach ($loaded as $name) {
            if (is_string($name) || $this->model->isRelation((string) $name)) {
                $remaining[] = (string) $name;
            }
        }

        return $remaining === [] ? $this : $this->with($remaining);
    }

    /**
     * Flush the relationships being eagerly loaded.
     *
     * @return $this
     */
    public function withoutEagerLoads(): static
    {
        return $this->setEagerLoads([]);
    }

    /**
     * Get the "limit" value from the query or null if it's not set.
     */
    public function getLimit(): ?int
    {
        return $this->query->getLimit();
    }

    /**
     * Get the "offset" value from the query or null if it's not set.
     */
    public function getOffset(): ?int
    {
        return $this->query->getOffset();
    }

    /**
     * Get the default key name of the table.
     */
    protected function defaultKeyName(): string
    {
        return $this->getModel()->getKeyName();
    }

    /**
     * Get the model instance being queried.
     *
     * @return TModel
     */
    public function getModel(): Model
    {
        return $this->model;
    }

    /**
     * Get a fresh query builder with the model's default scopes and eager loads.
     *
     * @return Builder<TModel>
     */
    public function newQuery(): Builder
    {
        return $this->getModel()->newQuery();
    }

    /**
     * Set a model instance for the model being queried.
     *
     * @template TModelNew of Model
     *
     * @param TModelNew $model
     * @phpstan-this-out static<TModelNew>
     * @return static<TModelNew>
     */
    public function setModel(Model $model): static
    {
        // @phpstan-ignore assign.propertyType (the receiver's new model type takes effect after the call)
        $this->model = $model;

        $this->query->from($model->getTable());

        // @phpstan-ignore return.type (PHPDoc expresses type change that PHP can't verify at compile time)
        return $this;
    }

    /**
     * Qualify the given column name by the model's table.
     */
    public function qualifyColumn(Expression|string $column): string
    {
        $column = $column instanceof Expression ? $this->getGrammar()->getValue($column) : $column;

        return $this->applyTableAlias($column) ?? $this->model->qualifyColumn($column);
    }

    /**
     * Qualify the model's primary key for this query.
     */
    private function getQualifiedKeyName(): string
    {
        $key = $this->model->getQualifiedKeyName();

        return $this->applyTableAlias($key) ?? $key;
    }

    /**
     * Apply the query's table alias when it changes the column's qualifier.
     */
    private function applyTableAlias(string $column): ?string
    {
        $alias = $this->getTableAlias();

        if ($alias === null || $alias === ($table = $this->model->getTable())) {
            return null;
        }

        if (! str_contains($column, '.')) {
            return $alias . '.' . $column;
        }

        return str_starts_with($column, $table . '.') ? $alias . substr($column, strlen($table)) : null;
    }

    /**
     * Qualify the given columns with the model's table.
     *
     * @param array<array-key, Expression|string> $columns
     * @return array<array-key, string>
     */
    public function qualifyColumns(array $columns): array
    {
        $qualified = [];

        foreach ($columns as $key => $column) {
            $qualified[$key] = $this->qualifyColumn($column);
        }

        return $qualified;
    }

    /**
     * Get the name used to qualify columns in relationship queries.
     *
     * @internal
     */
    public function getSourceName(): string
    {
        return $this->getTableAlias() ?? $this->model->getTable();
    }

    /**
     * Get the alias or table name that qualifies the query's source columns.
     */
    protected function getTableAlias(): ?string
    {
        return $this->query->getFromAlias();
    }

    // Hypervel has no macros registered on one builder instance, and so no getMacro() or hasMacro().
    // Register a macro for every builder with the static macro() method.

    /**
     * Get the given global macro by name.
     */
    public static function getGlobalMacro(string $name): ?Closure
    {
        $macro = static::$macros[$name] ?? null;

        return $macro === null ? null : $macro(...);
    }

    /**
     * Checks if a global macro is registered.
     */
    public static function hasGlobalMacro(string $name): bool
    {
        return isset(static::$macros[$name]);
    }

    /**
     * Flush all static state.
     */
    public static function flushState(): void
    {
        static::$macros = [];
        static::$defaultModelCreation = [];
        static::$defaultModelHydration = [];
        self::$defaultBuilderHydration = [];
        self::$acceptsArrayRows = [];
    }

    // Hypervel's builder has no dynamic properties. $query->orWhere->active() is
    // orWhere(fn ($query) => $query->active()), and the table is getQuery()->from.

    /**
     * Dynamically handle calls into the query instance.
     *
     * @param array<array-key, mixed> $parameters
     */
    public function __call(string $method, array $parameters): mixed
    {
        // Without this, the call would reach the query builder and register the macro there.
        if ($method === 'macro' || $method === 'mixin') {
            throw new LogicException(sprintf('Call %s::%s() statically. A macro cannot be registered on one builder instance.', static::class, $method));
        }

        if (static::hasGlobalMacro($method)) {
            $callable = static::$macros[$method];

            if ($callable instanceof Closure) {
                // PHP cannot bind static closures to an instance or change the scope of some first-class callables.
                $callable = @$callable->bindTo($this, static::class)
                    ?? @$callable->bindTo(null, static::class)
                    ?? $callable;
            }

            return $callable(...$parameters);
        }

        if ($this->hasNamedScope($method)) {
            return $this->callNamedScope($method, $parameters);
        }

        if (in_array(strtolower($method), $this->passthru)) {
            return $this->toBase()->{$method}(...$parameters);
        }

        $this->forwardCallTo($this->query, $method, $parameters);

        return $this;
    }

    /**
     * Dynamically handle calls into the query instance.
     *
     * @param array<array-key, mixed> $parameters
     *
     * @throws BadMethodCallException
     */
    public static function __callStatic(string $method, array $parameters): mixed
    {
        if ($method === 'macro') {
            self::registerMacro(static::$macros, ...$parameters);

            return null;
        }

        if ($method === 'mixin') {
            // Preserve a named replace: false without changing the protected hook's signature.
            static::registerMixin($parameters[0] ?? $parameters['mixin'], $parameters[1] ?? $parameters['replace'] ?? true);

            return null;
        }

        if (! static::hasGlobalMacro($method)) {
            static::throwBadMethodCallException($method);
        }

        $callable = static::$macros[$method];

        if ($callable instanceof Closure) {
            $callable = @$callable->bindTo(null, static::class) ?? $callable;
        }

        return $callable(...$parameters);
    }

    /**
     * Register a global macro.
     *
     * @param array<string, callable> $macros
     */
    private static function registerMacro(array &$macros, string $name, callable $macro): void
    {
        $macros[$name] = $macro;
    }

    /**
     * Register the given mixin with the builder.
     *
     * @throws ReflectionException
     */
    protected static function registerMixin(object $mixin, bool $replace): void
    {
        $methods = (new ReflectionClass($mixin))->getMethods(
            ReflectionMethod::IS_PUBLIC | ReflectionMethod::IS_PROTECTED
        );

        foreach ($methods as $method) {
            if ($replace || ! static::hasGlobalMacro($method->name)) {
                static::macro($method->name, $method->invoke($mixin));
            }
        }
    }

    /**
     * Clone the Eloquent query builder.
     */
    public function clone(): static
    {
        return clone $this;
    }

    /**
     * Clone the Eloquent query builder without the given query properties.
     *
     * @param array<int, string> $properties
     */
    public function cloneWithout(array $properties): static
    {
        $clone = $this->clone();

        return $clone->setQuery($clone->getQuery()->cloneWithout($properties));
    }

    /**
     * Clone the Eloquent query builder without the given query bindings.
     *
     * @param array<int, string> $except
     */
    public function cloneWithoutBindings(array $except): static
    {
        $clone = $this->clone();

        // @phpstan-ignore argument.type (the underlying driver query can define additional binding types)
        return $clone->setQuery($clone->getQuery()->cloneWithoutBindings($except));
    }

    /**
     * Register a closure to be invoked on a clone.
     *
     * @return $this
     */
    public function onClone(Closure $callback): static
    {
        $this->onCloneCallbacks[] = $callback;

        return $this;
    }

    /**
     * Force a clone of the underlying query builder when cloning.
     */
    public function __clone(): void
    {
        $this->query = clone $this->query;

        foreach ($this->onCloneCallbacks as $onCloneCallback) {
            $onCloneCallback($this);
        }
    }
}
