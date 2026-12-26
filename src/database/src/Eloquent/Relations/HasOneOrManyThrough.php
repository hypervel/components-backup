<?php

declare(strict_types=1);

namespace Hypervel\Database\Eloquent\Relations;

use Closure;
use DateTimeInterface;
use Hypervel\Contracts\Database\Query\Expression;
use Hypervel\Contracts\Pagination\CursorPaginator;
use Hypervel\Contracts\Pagination\Paginator;
use Hypervel\Database\Eloquent\Builder;
use Hypervel\Database\Eloquent\Collection as EloquentCollection;
use Hypervel\Database\Eloquent\Model;
use Hypervel\Database\Eloquent\ModelNotFoundException;
use Hypervel\Database\Eloquent\Relations\Concerns\InteractsWithDictionary;
use Hypervel\Database\Query\Grammars\MySqlGrammar;
use Hypervel\Pagination\Cursor;
use Hypervel\Pagination\LengthAwarePaginator;
use Hypervel\Support\Arr;
use Hypervel\Support\Collection as BaseCollection;
use Hypervel\Support\LazyCollection;
use Stringable;
use UnitEnum;

use function array_merge;
use function count;
use function is_array;
use function is_null;
use function is_string;
use function iterator_to_array;

/**
 * @template TRelatedModel of Model
 * @template TIntermediateModel of Model
 * @template TDeclaringModel of Model
 * @template TResult
 *
 * @extends Relation<TRelatedModel, TIntermediateModel, TResult>
 *
 * @method TQuery getRelationExistenceCountQuery<TQuery of Builder<TRelatedModel>, TParentQuery of Builder<TDeclaringModel>>(TQuery $query, TParentQuery $parentQuery)
 */
abstract class HasOneOrManyThrough extends Relation
{
    use InteractsWithDictionary;

    /** @internal */
    public const string THROUGH_ALIAS = 'hypervel_reserved_through';

    /**
     * The intermediate table needs its own name when it also supplies the related models.
     */
    protected ?string $throughAlias = null;

    /**
     * The "through" parent model instance.
     *
     * @var TIntermediateModel
     */
    protected Model $throughParent;

    /**
     * The far parent model instance.
     *
     * @var TDeclaringModel
     */
    protected Model $farParent;

    /**
     * The near key on the relationship.
     */
    protected string $firstKey;

    /**
     * The far key on the relationship.
     */
    protected string $secondKey;

    /**
     * The local key on the relationship.
     */
    protected string $localKey;

    /**
     * The local key on the intermediary model.
     */
    protected string $secondLocalKey;

    /**
     * Morph identities that also constrain one-of-many subqueries.
     *
     * @var array<string, string>
     */
    protected array $morphConstraints = [];

    /**
     * Create a new has many through relationship instance.
     *
     * @param Builder<TRelatedModel> $query
     * @param TDeclaringModel $farParent
     * @param TIntermediateModel $throughParent
     */
    public function __construct(Builder $query, Model $farParent, Model $throughParent, string $firstKey, string $secondKey, string $localKey, string $secondLocalKey)
    {
        $this->localKey = $localKey;
        $this->firstKey = $firstKey;
        $this->secondKey = $secondKey;
        $this->farParent = $farParent;
        $this->throughParent = $throughParent;
        $this->secondLocalKey = $secondLocalKey;

        if ($throughParent->getTable() === $query->getModel()->getTable()) {
            $this->throughAlias = self::THROUGH_ALIAS;
        }

        parent::__construct($query, $throughParent);
    }

    /**
     * Set the base constraints on the relation query.
     */
    public function addConstraints(): void
    {
        $query = $this->getRelationQuery();

        $this->performJoin($query);

        if (static::shouldAddConstraints($this->farParent)) {
            $this->addKeyConstraint(
                $query,
                $this->getQualifiedFirstKeyName(),
                $this->prepareOwnerKey($this->farParent, $this->localKey, $this->farParent->getIdentifier($this->localKey))
            );
        }
    }

    /**
     * Constrain the relationship to records of the given morph class.
     *
     * @return $this
     */
    public function whereMorphClass(string $column, string $morphClass): static
    {
        $this->morphConstraints[$column] = $morphClass;
        $this->query->where($column, $morphClass);

        return $this;
    }

    /**
     * Set the join clause on the query.
     *
     * @param null|Builder<TRelatedModel> $query
     */
    protected function performJoin(?Builder $query = null): void
    {
        $this->joinThroughParent($query ?? $this->query, $this->getQualifiedFarKeyName(), $this->throughAlias);
    }

    /**
     * Join the intermediate table and apply its soft-delete scope.
     *
     * @param Builder<TRelatedModel> $query
     */
    private function joinThroughParent(Builder $query, string $farKey, ?string $alias): void
    {
        $table = $this->throughParent->getTable();
        $parentKey = $alias === null ? $this->getQualifiedParentKeyName() : $alias . '.' . $this->secondLocalKey;

        $query->join($alias === null ? $table : $table . ' as ' . $alias, $parentKey, '=', $farKey);

        if ($this->throughParentSoftDeletes()) {
            $column = $alias === null
                ? $this->throughParent->getQualifiedDeletedAtColumn()
                : $alias . '.' . $this->throughParent->getDeletedAtColumn();

            $query->withGlobalScope('SoftDeletableHasManyThrough', static function ($query) use ($column) {
                $query->whereNull($column);
            });
        }
    }

    /**
     * Qualify a column on the intermediate table.
     *
     * @internal
     */
    public function qualifyThroughColumn(string $column): string
    {
        return $this->throughAlias === null
            ? $this->throughParent->qualifyColumn($column)
            : $this->throughAlias . '.' . $column;
    }

    /**
     * Get the fully-qualified parent key name.
     */
    public function getQualifiedParentKeyName(): string
    {
        return $this->qualifyThroughColumn($this->secondLocalKey);
    }

    /**
     * Determine whether "through" parent of the relation uses Soft Deletes.
     */
    public function throughParentSoftDeletes(): bool
    {
        return $this->throughParent::isSoftDeletable();
    }

    /**
     * Indicate that trashed "through" parents should be included in the query.
     *
     * @return $this
     */
    public function withTrashedParents(): static
    {
        $this->query->withoutGlobalScope('SoftDeletableHasManyThrough');

        return $this;
    }

    /**
     * Set the eager constraints from the declaring models.
     *
     * @param array<array-key, TDeclaringModel> $models
     */
    public function addEagerConstraints(array $models): void
    {
        $whereIn = $this->whereInMethod($this->farParent, $this->localKey);

        $this->whereInEager(
            $whereIn,
            $this->getQualifiedFirstKeyName(),
            $this->getKeysForQuery($models, $this->localKey),
            $this->getRelationQuery(),
        );
    }

    /**
     * Build model dictionary keyed by the relation's foreign key.
     *
     * @param EloquentCollection<int, TRelatedModel> $results
     * @return array<array<array-key, TRelatedModel>>
     */
    protected function buildDictionary(EloquentCollection $results): array
    {
        $dictionary = [];

        $isAssociative = Arr::isAssoc($results->all());

        // The through key is the database's text, which can differ from the parent's.
        $readDate = $this->farParent->getDateKeyReader($this->localKey);

        // First we will create a dictionary of models keyed by the foreign key of the
        // relationship as this will allow us to quickly access all of the related
        // models without having to do nested looping which will be quite slow.
        foreach ($results as $key => $result) {
            $throughKey = $result->hypervel_through_key; // @phpstan-ignore property.notFound (through key alias the relation's query selects)
            $throughKey = $this->getDictionaryKey($readDate !== null && is_string($throughKey) ? $readDate($throughKey) : $throughKey);

            if ($isAssociative) {
                // @phpstan-ignore offsetAccess.invalidOffset (the join excludes rows without a through key)
                $dictionary[$throughKey][$key] = $result;
            } else {
                // @phpstan-ignore offsetAccess.invalidOffset (the join excludes rows without a through key)
                $dictionary[$throughKey][] = $result;
            }
        }

        return $dictionary;
    }

    // Unlike Laravel, there is no findOrNew(), firstOrNew(), firstOrCreate(), createOrFirst(), restoreOrCreate(),
    // createOrRestore(), updateOrCreate() or incrementOrCreate() here: the row they make is not linked through
    // the intermediate model. Write through the relation that owns the foreign key.

    // Unlike Laravel, there is no firstWhere(): write where(...)->first().

    /**
     * Execute the query and get the first related model.
     *
     * @param array<int, Expression|string> $columns
     * @return null|TRelatedModel
     */
    public function first(array $columns = ['*']): ?Model
    {
        $results = $this->limit(1)->get($columns);

        return count($results) > 0 ? $results->first() : null;
    }

    /**
     * Execute the query and get the first result or throw an exception.
     *
     * @param array<int, Expression|string> $columns
     * @return TRelatedModel
     *
     * @throws ModelNotFoundException<TRelatedModel>
     */
    public function firstOrFail(array $columns = ['*']): Model
    {
        if (! is_null($model = $this->first($columns))) {
            return $model;
        }

        throw (new ModelNotFoundException)->setModel($this->related::class);
    }

    // Unlike Laravel, there is no firstOr(): write first() ?? ..., which the analyzer narrows.

    /**
     * Find a related model by its primary key.
     *
     * Unlike Laravel, this takes one key, which is never null or a bool. A list of keys goes to findMany().
     *
     * @param array<int, Expression|string> $columns
     * @return null|TRelatedModel
     */
    public function find(DateTimeInterface|Model|Stringable|UnitEnum|float|int|string $id, array $columns = ['*']): ?Model
    {
        Model::ensureSingleKey($id);

        return $this->whereKey($id)->first($columns);
    }

    // Unlike Laravel, there is no findSole(): it is whereKey($id)->sole().

    /**
     * Find multiple related models by their primary keys.
     *
     * @param iterable<array-key, mixed> $ids
     * @param array<int, Expression|string> $columns
     * @return EloquentCollection<int, TRelatedModel>
     */
    public function findMany(iterable $ids, array $columns = ['*']): EloquentCollection
    {
        $ids = is_array($ids) ? $ids : iterator_to_array($ids, false);

        if ($ids === []) {
            return $this->getRelated()->newCollection();
        }

        return $this->whereKey($ids)->get($columns);
    }

    /**
     * Find a related model by its primary key or throw an exception.
     *
     * @param array<int, Expression|string> $columns
     * @return TRelatedModel
     *
     * @throws ModelNotFoundException<TRelatedModel>
     */
    public function findOrFail(DateTimeInterface|Model|Stringable|UnitEnum|float|int|string $id, array $columns = ['*']): Model
    {
        return $this->find($id, $columns)
            ?? throw (new ModelNotFoundException)->setModel($this->related::class, $id instanceof Model ? $id->getKey() : $id);
    }

    /**
     * Find multiple related models by their primary keys or throw an exception naming the missing keys.
     *
     * @param iterable<array-key, mixed> $ids
     * @param array<int, Expression|string> $columns
     * @return EloquentCollection<int, TRelatedModel>
     *
     * @throws ModelNotFoundException<TRelatedModel>
     */
    public function findManyOrFail(iterable $ids, array $columns = ['*']): EloquentCollection
    {
        // findMany() and the comparison below both read the IDs, which a generator produces only once.
        $ids = $this->query->normalizeFindIds($ids);
        $result = $this->findMany($ids, $columns);

        if (($missing = $result->missingKeys($ids, forDatabase: true)) !== []) {
            throw (new ModelNotFoundException)->setModel($this->related::class, $missing);
        }

        return $result;
    }

    // Unlike Laravel, there is no findOr(): write find($id) ?? ..., which the analyzer narrows.

    /**
     * Execute the query as a "select" statement.
     *
     * @param array<int, Expression|string> $columns
     * @return EloquentCollection<int, TRelatedModel>
     */
    public function get(array $columns = ['*']): BaseCollection
    {
        $builder = $this->prepareQueryBuilder($columns);

        $models = $builder->getModels();

        // If we actually found models we will also eager load any relationships that
        // have been specified as needing to be eager loaded. This will solve the
        // n + 1 query problem for the developer and also increase performance.
        if (count($models) > 0) {
            $models = $builder->eagerLoadRelations($models);
        }

        return $this->query->applyAfterQueryCallbacks(
            $this->related->newCollection($models)
        );
    }

    /**
     * Get a paginator for the "select" statement.
     *
     * @param null|(Closure(int): ?int)|int $perPage
     * @param array<int, Expression|string> $columns
     * @param null|(Closure(): ?int)|int $total
     * @return LengthAwarePaginator<int, TRelatedModel, EloquentCollection<int, TRelatedModel>>
     */
    public function paginate(Closure|int|null $perPage = null, array $columns = ['*'], string $pageName = 'page', ?int $page = null, Closure|int|null $total = null): mixed
    {
        $this->query->addSelect($this->shouldSelect($columns));

        return $this->query->paginate($perPage, $columns, $pageName, $page, $total);
    }

    /**
     * Paginate the given query into a simple paginator.
     *
     * @param array<int, Expression|string> $columns
     * @return Paginator<int, TRelatedModel>
     */
    public function simplePaginate(?int $perPage = null, array $columns = ['*'], string $pageName = 'page', ?int $page = null): mixed
    {
        $this->query->addSelect($this->shouldSelect($columns));

        return $this->query->simplePaginate($perPage, $columns, $pageName, $page);
    }

    /**
     * Paginate the given query into a cursor paginator.
     *
     * @param array<int, Expression|string> $columns
     * @return CursorPaginator<int, TRelatedModel>
     */
    public function cursorPaginate(
        ?int $perPage = null,
        array $columns = ['*'],
        string $cursorName = 'cursor',
        Cursor|string|null $cursor = null,
    ): mixed {
        $this->query->addSelect($this->shouldSelect($columns));

        return $this->query->cursorPaginate($perPage, $columns, $cursorName, $cursor);
    }

    /**
     * Set the select clause for the relation query.
     *
     * @param array<int, Expression|string> $columns
     * @return array<int, Expression|string>
     */
    protected function shouldSelect(array $columns = ['*']): array
    {
        if ($columns === ['*']) {
            $columns = [$this->related->qualifyColumn('*')];
        }

        return array_merge($columns, [$this->getQualifiedFirstKeyName() . ' as hypervel_through_key']);
    }

    /**
     * Touch all of the related models for the relationship.
     */
    public function touch(): void
    {
        $model = $this->getRelated();

        $columns = $this->getTouchAttributes($model);

        if ($columns === []) {
            return;
        }

        $key = $model->getKeyName();

        // Pluck applies casts; restore binary binding intent for keys selected by the framework.
        $ids = $this->allRelatedIds()->map(fn ($id) => $model->encodeBinaryAttributeForDatabase($key, $id));

        // The selection already applied the relation's scopes, including explicit removals.
        $this->updateRelatedKeys(
            $model->newQueryWithoutRelationships()->withoutGlobalScopes(),
            $model->getQualifiedKeyName(),
            $ids,
            $columns,
        );
    }

    /**
     * Get all of the IDs for the related models.
     *
     * @return BaseCollection<int, int|string>
     */
    public function allRelatedIds(): BaseCollection
    {
        $key = $this->related->getQualifiedKeyName();

        return (clone $this->query)->select($key)->pluck($key);
    }

    /**
     * Chunk the results of the query.
     *
     * @param callable(EloquentCollection<int, TRelatedModel>, int): mixed $callback
     */
    public function chunk(int $count, callable $callback): bool
    {
        return $this->prepareQueryBuilder()->chunk($count, $callback);
    }

    /**
     * Chunk the results of a query by comparing numeric IDs.
     *
     * @param callable(EloquentCollection<int, TRelatedModel>, int): mixed $callback
     */
    public function chunkById(int $count, callable $callback, ?string $column = null, ?string $alias = null): bool
    {
        $column ??= $this->getRelated()->getQualifiedKeyName();

        $alias ??= $this->related->hasPrimaryKey() ? $this->related->getKeyName() : null;

        return $this->prepareQueryBuilder()->chunkById($count, $callback, $column, $alias);
    }

    /**
     * Chunk the results of a query by comparing IDs in descending order.
     *
     * @param callable(EloquentCollection<int, TRelatedModel>, int): mixed $callback
     */
    public function chunkByIdDesc(int $count, callable $callback, ?string $column = null, ?string $alias = null): bool
    {
        $column ??= $this->getRelated()->getQualifiedKeyName();

        $alias ??= $this->related->hasPrimaryKey() ? $this->related->getKeyName() : null;

        return $this->prepareQueryBuilder()->chunkByIdDesc($count, $callback, $column, $alias);
    }

    /**
     * Execute a callback over each item while chunking by ID.
     *
     * @param callable(TRelatedModel, int): mixed $callback
     */
    public function eachById(callable $callback, int $count = 1000, ?string $column = null, ?string $alias = null): bool
    {
        $column ??= $this->getRelated()->getQualifiedKeyName();

        $alias ??= $this->related->hasPrimaryKey() ? $this->related->getKeyName() : null;

        return $this->prepareQueryBuilder()->eachById($callback, $count, $column, $alias);
    }

    /**
     * Get a generator for the given query.
     *
     * @return LazyCollection<int, TRelatedModel>
     */
    public function cursor(): mixed
    {
        return $this->prepareQueryBuilder()->cursor();
    }

    /**
     * Execute a callback over each item while chunking.
     *
     * @param callable(TRelatedModel, int): mixed $callback
     */
    public function each(callable $callback, int $count = 1000): bool
    {
        return $this->chunk($count, function ($results) use ($callback) {
            foreach ($results as $key => $value) {
                if ($callback($value, $key) === false) {
                    return false;
                }
            }
        });
    }

    /**
     * Run a map over each item while chunking.
     *
     * @template TReturn
     *
     * @param callable(TRelatedModel): TReturn $callback
     * @return BaseCollection<int, TReturn>
     */
    public function chunkMap(callable $callback, int $count = 1000): BaseCollection
    {
        $collection = new BaseCollection;

        $this->chunk($count, function (BaseCollection $items) use ($collection, $callback): void {
            $items->each(function (mixed $item) use ($collection, $callback): void {
                $collection->push($callback($item));
            });
        });

        return $collection;
    }

    /**
     * Query lazily, by chunks of the given size.
     *
     * @return LazyCollection<int, TRelatedModel>
     */
    public function lazy(int $chunkSize = 1000): mixed
    {
        return $this->prepareQueryBuilder()->lazy($chunkSize);
    }

    /**
     * Query lazily, by chunking the results of a query by comparing IDs.
     *
     * @return LazyCollection<int, TRelatedModel>
     */
    public function lazyById(int $chunkSize = 1000, ?string $column = null, ?string $alias = null): mixed
    {
        $column ??= $this->getRelated()->getQualifiedKeyName();

        $alias ??= $this->related->hasPrimaryKey() ? $this->related->getKeyName() : null;

        return $this->prepareQueryBuilder()->lazyById($chunkSize, $column, $alias);
    }

    /**
     * Query lazily, by chunking the results of a query by comparing IDs in descending order.
     *
     * @return LazyCollection<int, TRelatedModel>
     */
    public function lazyByIdDesc(int $chunkSize = 1000, ?string $column = null, ?string $alias = null): mixed
    {
        $column ??= $this->getRelated()->getQualifiedKeyName();

        $alias ??= $this->related->hasPrimaryKey() ? $this->related->getKeyName() : null;

        return $this->prepareQueryBuilder()->lazyByIdDesc($chunkSize, $column, $alias);
    }

    /**
     * Prepare the query builder for query execution.
     *
     * @param array<int, Expression|string> $columns
     * @return Builder<TRelatedModel>
     */
    protected function prepareQueryBuilder(array $columns = ['*']): Builder
    {
        $builder = $this->query->applyScopes();

        return $builder->addSelect(
            $this->shouldSelect($builder->getQuery()->columns ? [] : $columns)
        );
    }

    /**
     * Add the constraints for an internal relationship existence query.
     *
     * Unlike Laravel, which inherits Relation's types, the parent query is the declaring model's: Relation's
     * parent here is the intermediate model.
     *
     * @param Builder<TRelatedModel> $query
     * @param Builder<TDeclaringModel> $parentQuery
     * @return Builder<TRelatedModel>
     */
    public function getRelationExistenceQuery(Builder $query, Builder $parentQuery, mixed $columns = ['*']): Builder
    {
        $source = $parentQuery->getSourceName();

        if ($source === $query->getSourceName()) {
            return $this->getRelationExistenceQueryForSelfRelation($query, $parentQuery, $columns);
        }

        if ($source === $this->throughParent->getTable()) {
            return $this->getRelationExistenceQueryForThroughSelfRelation($query, $parentQuery, $columns);
        }

        $this->performJoin($query);

        return $query->select($columns)->whereColumn(
            $parentQuery->qualifyColumn($this->getQualifiedLocalKeyName()),
            '=',
            $this->getQualifiedFirstKeyName()
        );
    }

    /**
     * Add the constraints for a relationship query on the same table.
     *
     * @template TQuery of Builder<TRelatedModel>
     *
     * @param TQuery $query
     * @param Builder<TDeclaringModel> $parentQuery
     * @return TQuery
     */
    public function getRelationExistenceQueryForSelfRelation(Builder $query, Builder $parentQuery, mixed $columns = ['*']): Builder
    {
        $query->from($query->getModel()->getTable() . ' as ' . $hash = $this->getRelationCountHash());

        $this->joinThroughParent($query, $hash . '.' . $this->secondKey, $this->throughAlias);

        $query->getModel()->setTable($hash);

        return $query->select($columns)->whereColumn(
            $parentQuery->qualifyColumn($this->localKey),
            '=',
            $this->getQualifiedFirstKeyName()
        );
    }

    /**
     * Add the constraints for a relationship query on the same table as the through parent.
     *
     * @template TQuery of Builder<TRelatedModel>
     *
     * @param TQuery $query
     * @param Builder<TDeclaringModel> $parentQuery
     * @return TQuery
     */
    public function getRelationExistenceQueryForThroughSelfRelation(Builder $query, Builder $parentQuery, mixed $columns = ['*']): Builder
    {
        $this->joinThroughParent($query, $this->getQualifiedFarKeyName(), self::THROUGH_ALIAS);

        return $query->select($columns)->whereColumn(
            $parentQuery->qualifyColumn($this->localKey),
            '=',
            self::THROUGH_ALIAS . '.' . $this->firstKey
        );
    }

    /**
     * Alias to set the "limit" value of the query.
     *
     * @return $this
     */
    public function take(int $value): static
    {
        return $this->limit($value);
    }

    /**
     * Set the "limit" value of the query.
     *
     * @return $this
     */
    public function limit(int $value): static
    {
        if ($this->farParent->exists) {
            $this->query->limit($value);
        } else {
            $column = $this->getQualifiedFirstKeyName();

            $grammar = $this->query->getQuery()->getGrammar();

            if ($grammar instanceof MySqlGrammar && $grammar->useLegacyGroupLimit($this->query->getQuery())) {
                $column = 'hypervel_through_key';
            }

            $this->query->groupLimit($value, $column);
        }

        return $this;
    }

    /**
     * Get the qualified foreign key on the related model.
     */
    public function getQualifiedFarKeyName(): string
    {
        return $this->getQualifiedForeignKeyName();
    }

    /**
     * Get the foreign key on the "through" model.
     */
    public function getFirstKeyName(): string
    {
        return $this->firstKey;
    }

    /**
     * Get the qualified foreign key on the "through" model.
     */
    public function getQualifiedFirstKeyName(): string
    {
        return $this->qualifyThroughColumn($this->firstKey);
    }

    /**
     * Get the foreign key on the related model.
     */
    public function getForeignKeyName(): string
    {
        return $this->secondKey;
    }

    /**
     * Get the qualified foreign key on the related model.
     */
    public function getQualifiedForeignKeyName(): string
    {
        return $this->related->qualifyColumn($this->secondKey);
    }

    /**
     * Get the local key on the far parent model.
     */
    public function getLocalKeyName(): string
    {
        return $this->localKey;
    }

    /**
     * Get the qualified local key on the far parent model.
     */
    public function getQualifiedLocalKeyName(): string
    {
        return $this->farParent->qualifyColumn($this->localKey);
    }

    /**
     * Get the local key on the intermediary model.
     */
    public function getSecondLocalKeyName(): string
    {
        return $this->secondLocalKey;
    }
}
