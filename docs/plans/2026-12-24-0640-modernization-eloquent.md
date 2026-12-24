# Modernization: a strict Eloquent with declared columns

Branch `declared-columns`, worktree `components-modernization`. This plan gives the reasoning, the patterns and the order of the work. It does not list file-by-file edits: the code and its tests are the record of what was done.

## Purpose

Hypervel code is now written mostly by agents. Laravel's Eloquent was shaped for people typing by hand: it guesses names, accepts loose values, offers several ways to say one thing and fails quietly. Each of those is a place where an agent's mistake becomes a bug that no test or analyzer run reports.

The goal is an Eloquent where a model says everything about itself in one typed, checkable place, where every mistake fails loudly at the earliest point (analysis, then boot, then the call), and where there is one way to do each thing. The same work removes the per-call cost of working out what the loose forms meant.

## The rule for removals

The rule is in `AGENTS.md` ("Remove what only adds a second or looser way"): a removal that loses no end capability needs no owner approval and is not a cost to report. Apply it as three questions:

1. What can an application do with this that it cannot do another supported way? If the answer is "nothing", it goes.
2. Is the other way stricter, more explicit, or checkable by the analyzer? It nearly always is, at the price of a few more characters. Verbosity is not a cost.
3. What does keeping it cost? Count the silent failure modes, the second code path, the per-call work and the analyzer support that pretends the magic exists.

PHPStan rules and checks in `hypervel/phpstan` need only review consensus. Add one wherever a mistake can be caught at analysis time.

## What to look for

Check anything that matches one of these against the rule:

- **Meaning taken from a name.** A method or property whose name is parsed or matched by convention: `whereFooAndBar()`, `withFoo()`, `scopeFoo()`, `getFooAttribute()`, `bootFoo()`, `throughFoo()`. A typo becomes different behavior, not an error.
- **Two ways to declare one thing.** `$fillable` and `$guarded`, `$hidden` and `$visible`, `$casts` and `casts()`, attribute and property forms.
- **Values guessed when left out.** Foreign keys from class names, pivot tables from two model names, relation names from a backtrace, key types from traits or values.
- **Lists of strings that name columns or relations.** The analyzer cannot check them reliably, and a misspelled entry does nothing. Put the fact on the column instead.
- **Silent fallbacks.** Null for something missing, input quietly dropped, a slower path taken without a word.
- **Loose values.** A write that accepts a string where an int is stored, cast names with several spellings, parameters typed `mixed` that take three shapes.
- **Process-wide switches that change what code means.** Static flags such as strict mode or unguarding. In a long-lived worker they also change behavior for every other request.
- **Per-instance changes to a fact about the class.** `makeHidden()`, `mergeCasts()`, `setDateFormat()`. They stop the class's behavior from being worked out once.
- **Work repeated per call to support a convention.** `method_exists()`, reflection, string building or a backtrace on a read, write or query path.

## What stays

These can look like magic but each carries something an application needs:

- Per-instance `setTable()` and `setConnection()`: tenant and partitioned tables.
- Global scopes, model events and observers.
- `withCasts()`: typing a computed column a query selects.
- `Attribute` accessors and mutators, cast classes and `Castable`.
- `resolveRelationUsing()` and macros: how packages extend models and builders. The analyzer already understands both.
- Scoped callbacks such as `withoutEvents()` and `withoutTimestamps()`: they are coroutine-scoped and end with the callback, unlike a process-wide switch.
- `forceFill()` and `forceCreate()`: the explicit way around mass-assignment protection.
- Query methods called on a relation, such as `$user->posts()->where(...)`: that is the relation's query interface.
- `$perPage`, `$connection` and `$table`: typed settings of the class with one form each. `$table` and `$connection` can also change per instance, which is why they are properties and not attributes.
- The relation name `belongsTo()` reads from a bounded backtrace. The owner rejected passing `__FUNCTION__` as noise.
- `SoftDeletes::softDeleted()`: it registers the `trashed` listener, and cannot take that name because `trashed()` is the instance check.
- The lookup attributes of `firstOrNew()`, `firstOrCreate()` and `updateOrCreate()` are filled like any others and throw when not fillable. Assigning them directly would let request input past the fillable check. A caller with a lookup key that is not fillable goes through the owning relation, or uses `first()` and `forceCreate()`.
- Enum route binding, `findOrFail()`, `firstOrFail()`, `sole()` and `abort()`: each is explicit at the call site.
- The nested set's `up()` and `down()` return bool: the answer is whether there was a sibling to move past, not whether a write worked.

## Settled design: declared columns

A model names a columns class. The class declares each column as a typed public property, and the type is the column's cast, its nullability and what a write accepts.

```php
use Carbon\CarbonImmutable;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\Concerns\TimestampColumns;
use Hypervel\Database\Eloquent\Columns\DatabaseDefault;
use Hypervel\Database\Eloquent\Columns\Decimal;
use Hypervel\Database\Eloquent\Columns\Fillable;
use Hypervel\Database\Eloquent\Columns\Hidden;
use Hypervel\Database\Eloquent\Columns\PrimaryKey;
use Hypervel\Database\Eloquent\Model;

class FlightColumns extends Columns
{
    use TimestampColumns;

    #[PrimaryKey]
    public int $id;

    #[Fillable]
    public int $airline_id;

    #[Fillable]
    public string $number;

    #[Fillable]
    public FlightStatus $status;

    #[Fillable]
    #[Decimal(2)]
    public string $price;

    #[Hidden]
    public ?string $booking_secret;

    public ?array $tags;

    public Collection $crew;

    #[DatabaseDefault]
    public int $votes;

    public ?CarbonImmutable $departed_at;
}

#[UseColumns(FlightColumns::class)]
class Flight extends Model
{
    protected ?string $table = 'flights';
}
```

The cast implied by `Collection` is part of the remaining work below; the rest of the example is implemented.

The rules, all enforced in `ColumnMap::fromClass()` and `HasAttributes::ensureModelSuitsDeclaredColumns()`:

- The columns class extends `Eloquent\Columns`. Properties are public, typed and non-static, and have no default until default values on columns are implemented. A property is not `readonly`, has no hooks and no asymmetric visibility: the class is never instantiated, so PHP would enforce none of them. A property has one type, or `int|string` for an id that holds either. Dates are `CarbonImmutable`. Enums are backed.
- Markers say what a type cannot: `#[Cast]`, `#[Decimal(scale)]`, `#[DateOnly]`, `#[DatabaseDefault]` (read back after an insert that left it out), `#[DatabaseGenerated]` (never written by the application, read back after every insert and update). `#[Cast]` may not name a type the property type already declares.
- Writes take the declared type exactly. Null needs a nullable column. A name that is not a column, including a JSON path, is rejected unless a set mutator handles it.
- The key is the column marked `#[PrimaryKey]`: a non-nullable int or string, whose type is the key type. An int key is incrementing unless it is marked `#[PrimaryKey(incrementing: false)]`; a string key never is. A model or pivot that marks none has no key.
- A model has timestamps when its columns class marks a column with `#[CreatedAt]` or `#[UpdatedAt]`, and it uses `SoftDeletes` exactly when a column is marked `#[DeletedAt]`. A declared pivot uses its own markers, whatever its relation says.
- `#[Fillable]` marks what `fill()` accepts: a column, or the `Attribute` method of a name that is not a column. `#[Hidden]` marks a column serialization leaves out. Nothing else is fillable or hidden.
- The model has no `$casts`, `casts()`, `$keyType`, `$refreshes`, `$primaryKey`, `$incrementing`, `$fillable`, `$guarded`, `$hidden` or `$timestamps`, does not override `CREATED_AT` or `UPDATED_AT` or define `DELETED_AT`, and does not override the conversion methods in `DECLARED_COLUMN_METHODS`. The setters of one instance (`setKeyName()`, `setKeyType()`, `setIncrementing()`, `fillable()`, `mergeFillable()`, `guard()`, `mergeGuarded()`) throw on it.
- A database-side value that the application also writes (a trigger rewriting a saved value) is not supported. Either the application normalizes the value or the database owns the column.
- A column read back after an insert holds the row as inserted. Where the database has `RETURNING` that is what it returns, so a change an `AFTER INSERT` trigger makes shows only after `refresh()`. A trigger that fills a column on insert belongs in `BEFORE INSERT`. No marker is added for this.

Supporting pieces: `model:verify-schema` compares declared columns with the live table, including a `#[DatabaseGenerated]` or `#[DatabaseDefault]` marker the table does not back, and is run from a test with `artisan()`. It checks the key both ways against the table's unique indexes, leaving out partial ones: a single-column primary key with no `#[PrimaryKey]`, and a marked column that is neither in the primary key nor the only column of a unique index, which includes a table that makes nothing unique. A marked column that is one part of a composite primary key passes (a partitioned table). A table whose primary key is reported as not unique is not judged: ClickHouse reports key positions, never uniqueness. The analyzer types reads and writes from the columns class, and `hypervel.modelDeclaration` reports a rejected declaration with the message the model would throw.

## How a removal is done

Every removal is finished only when all of these are done:

1. **Find every consumer.** Search `src/`, `tests/`, the PHPStan extension, `src/docs/`, the skeletons, and the monorepo's `apps/`, `packages/hypervel/` and `packages/hypervel-dev/`. Search for wrappers and string references, not only direct calls.
2. **Confirm the replacement covers each supported use.** If one has no replacement, the removal loses a capability and goes to the owner with the use, the alternatives and a recommendation.
3. **Remove the machinery, keep a rejection.** PHP ignores an unread property or attribute without a word, so the old form must throw and name its replacement. Use the place that already sees it:
   - a property, class attribute or method name on a model: a class-level check that boot runs once per class. `Model::ensureValidDeclaration()` runs all of them (`ensureSupportedModelConfiguration()`, the method loop in `resolveTraitMethods()` and `ensureModelSuitsDeclaredColumns()`), and the analyzer's `ModelDeclarationRule` calls it, so every rejected form is also an analysis error with the same message. Rejected properties go in `Model::UNSUPPORTED_PROPERTIES`;
   - a method family reached through `__call()`: throw there, as `Query\Builder::__call()` does for dynamic wheres;
   - a public method kept only to reject calls: `#[Unsupported]` with the replacement as its message.
4. **Fix the analyzer.** Delete the support that pretended the magic exists. Add each removed method, or removed family of dynamic methods, to `RemovedMethodRule` with its replacement: removed methods keep no runtime stub. A form removed from a method that stays, such as names passed as separate arguments, is rejected with a `func_num_args()` guard, which `ExtraArgumentsRule` reports. Where another runtime rejection would come late, add a rule that reports the old form during analysis.
5. **Convert the tests.** A test of behavior that survives keeps its intent and uses the replacement. A test of the removed feature is deleted with a `REMOVED:` comment where it stood, and a test of the rejection is added. Never loosen an assertion to make a conversion pass.
6. **Write it down.** User docs in `src/docs/`, an entry in `src/docs/porting-from-laravel.md`, the package's `DIFFERENCES.md`, and a short source comment where the removed code would sit.
7. **Verify.** `composer lint:fix`, `composer analyse`, the affected test directories, and `composer test:phpstan` when the extension or its tests changed. Local database tests run on SQLite only; MySQL, MariaDB and PostgreSQL run in CI.
8. **Measure hot paths.** When a read, write, hydration or serialization path changes, benchmark it with the method in `docs/agents/performance-audits.md`, after the owner confirms the machine is idle.

Monorepo consumers are changed on the monorepo's `main` once the framework change they depend on is merged, with peer review.

## The patterns

"With conversion" means its fixtures are converted in the same pass that gives each model its columns class, so each model file is edited once. Where a row's replacement is a column marker that step 3 has implemented, a model with `#[UseColumns]` already rejects the old form, and what remains is converting the models and rejecting it on every model (step 6). "After conversion" means it needs every model to declare its columns first.

### Done

The finished removals, with the reason and replacement for each, are in [the record of finished removals](2026-12-24-0640-modernization-eloquent-done.md). It is the source for the PR body and is not needed to implement the remaining steps. Add a row there when a removal is finished.

### With conversion

| Pattern | Why it goes | Replacement | Notes |
| --- | --- | --- | --- |
| `scopeFoo()` | Meaning from a name | Protected method with `#[Scope]` | Framework uses: Telescope, Notifications, Permission. `NoLegacyModelScopesRule` goes once the shared class-level check rejects the name, since the analyzer then reports it |
| `getFooAttribute()` and `setFooAttribute()` | Meaning from a name; scanned by reflection | A method returning `Attribute` | Removes the mutator name cache and the legacy branches of the read and write paths |
| `boot{Trait}()` and `initialize{Trait}()` names | Meaning from a name; breaks when the trait is renamed | `#[Boot]` and `#[Initialize]` | Apply the approved `AGENTS.md` wording below in the same change |
| `$hidden` | String list away from the column; a typo leaks a secret | `#[Hidden]` on the column in the columns class | `getHidden()` stays as a read backed by the column map, for `ModelInspector` and `TinkerCaster`. The serialized column list is built once per class. Hiding a relation is left to resources |
| `$fillable`, `fillable()`, `mergeFillable()` | String list away from the columns; a per-instance change to a class fact; each filled key is searched for in the list | `#[Fillable]` on the column in the columns class, or on the `Attribute` method of a name that only has a set mutator | The fillable names are built once per class, so the check is one lookup. The boot check reads only the method's declaration; a marked accessor without a setter is reported in analysis from its `TSet` type, and throws when the name is first written |
| `$guarded`, `mergeGuarded()`, `unguard()`, `reguard()`, `unguarded()` | `$guarded` is a second form, and guarding asks the database for the table's columns. The unguard methods are a second way around protection, and every `fill()` reads coroutine context to check for them | `forceFill()` and `forceCreate()`, which assign directly | Factories, `Builder::forceCreate()` and the insert helpers build their models with `forceFill()`. Seeders use `forceCreate()` |
| `$primaryKey`, `$incrementing`, `setKeyName()`, `setIncrementing()`, `setKeyType()` | A string naming a column, and two more settings that follow from that column | `#[PrimaryKey]` on the key column in the columns class. An int key the database does not number is `#[PrimaryKey(incrementing: false)]`; a string key never increments. A model without a key has no marker | Nothing in the framework changes the key name or incrementing per instance. Scout's `RemoveFromSearch` sets the key type on a rebuilt model, and skips that for a declared model; the call goes with `setKeyType()` |
| `$timestamps`, the `CREATED_AT`, `UPDATED_AT` and `DELETED_AT` constants, and `$model->timestamps = false` on an instance | The model says it has timestamps and names their columns in one place while the columns class declares them in another, so the two can disagree | `#[CreatedAt]`, `#[UpdatedAt]` and `#[DeletedAt]` on the columns. `TimestampColumns` carries the first two and `SoftDeleteColumns` the third, so a columns class still says `use TimestampColumns;`. A model has timestamps when its columns are marked; one with only a created-at column marks only that | `SoftDeletes` stays for its methods. `withoutTimestamps()` is the way to skip them for a call: `EloquentUserProvider::updateRememberToken()` sets `$user->timestamps = false` around its save and changes to it. Removes the per-instance timestamp checks in `AsPivot`, the `'created_at'` fallback of `latest()` and `oldest()` (they already throw for a declared model with no `#[CreatedAt]`), and the `get_class_vars()` read in `isIgnoringTouch()` |
| `HasUuids`, `HasUlids`, `HasVersion4Uuids`, `HasUniqueStringIds`, `HasUniqueIds`, `uniqueIds()` and `$usesUniqueIds` | A trait on the model plus a string list of columns says what one marker on the column can say | `#[Uuid]` (version 7; `#[Uuid(version: 4)]` for version 4) or `#[Ulid]` on the column. The value is generated for a new record as the traits do today, including through the builder's inserts and upserts | With `#[PrimaryKey]` the marker means the key does not increment. A custom generator goes in a `creating` hook with `#[PrimaryKey(incrementing: false)]`. The two `newUniqueId()` overrides outside the built-in traits, `HasPermissionPartition` and `HasActivityTenancy`, are replaced by the tenant model variants |
| `#[Cast]` naming a built-in cast the property type already says, such as `#[Cast(AsCollection::class)] public Collection $crew` | The same fact written twice, with nothing checking the two agree | The type implies the cast for `Collection`, `ArrayObject`, `Stringable`, `HtmlString`, `Uri` and `Fluent`. `#[Cast]` stays for custom casts and casts that take parameters | Check a cast class's declared `get()` return type against the property type, at boot and in analysis. `AsCollection` and `AsArrayObject` store null as the JSON text `'null'` unless `:nullable` is passed, so `whereNull()` misses the row: they always store SQL `NULL`, and `:nullable` and both `nullable()` builders go (`RemovedMethodRule`) |
| `AsEnumCollection` and `AsEnumArrayObject` taking a unit enum, and writing raw values unchecked | `get()` falls back to `constant()` for a unit enum, where every other enum column is backed. `set()` stores any string or int as it is, so `['bogus']` saves and the next read throws | A backed enum class is required, and every written item must be a case of it | Both casts take a parameter, so they stay under `#[Cast]`. Fixtures that use a unit enum or write raw values are converted with their model |
| `$attributes` and `defaults()` | String keys holding stored values, away from the column, and two ways to say one thing. A misspelled key is inserted as a column | A default value on the column property: `public int $votes = 0;` or `public FlightStatus $status = FlightStatus::Pending;`. PHP checks its type at compile time, and its stored form is worked out once per class | A default that has to be computed goes in a `creating` hook. Reject a default together with `#[DatabaseDefault]`, `#[DatabaseGenerated]`, an incrementing `#[PrimaryKey]`, `#[CreatedAt]`, `#[UpdatedAt]`, `#[Uuid]` or `#[Ulid]`. In step 6, reject `$attributes` declared on a subclass. `Model` declares the property itself as its storage, so the check compares the declaring class and cannot be a plain `UNSUPPORTED_PROPERTIES` entry |
| Built-in cast names inside `#[Cast]`, such as `'encrypted'`, `'encrypted:array'` and `'hashed'`, and the `AsEncrypted...` cast classes | Strings the analyzer cannot check, and a cast that hides the value's real type | `#[Encrypted]` beside the column's real type, as in `#[Encrypted] public array $payload;`, and `#[Hashed]` on a string column. `#[Cast]` then takes only a class name | Reject `#[Hashed]` on a type other than string, and `#[Encrypted]` together with `#[PrimaryKey]`, `#[Hashed]` or `#[DatabaseGenerated]` |
| An insert that leaves out a required column | It fails with a different SQL error on each database, and none names the model | The column map lists what an insert must supply: each column that is not nullable, has no default value, and is not `#[DatabaseDefault]`, `#[DatabaseGenerated]`, an incrementing key, a timestamp marker, `#[Uuid]` or `#[Ulid]`. `performInsert()`, after the `creating` hooks, and the builder's `insert()` and `upsert()` check it and name the missing column | A nullable column left out is stored as null, which is what an unset nullable column already reads as |
| Builder writes that skip the column rules: `update()`, `updateFrom()`, `insert()`, `insertOrIgnore()`, `insertGetId()`, `upsert()`, and the extra columns of `increment()` and `decrement()` | A query write takes raw values: no type check, no conversion to the stored form, and `#[DatabaseGenerated]` is not enforced. That is a second, looser write rule | On a declared model these pass each value through the compiled write conversion the model uses. An `Expression` passes through untouched, table qualifiers are stripped, and a JSON path is checked by its base column. `DB::table()` stays the raw way in | Measure first: it is one pass over the values per write. Once builder inserts apply defaults, generated ids, timestamps and conversions, `fillForInsert()` and the `fillAndInsert...()` methods are redundant and go |
| Relation methods found by `method_exists()` on every relation read, with or without a return type | A helper method can be taken for a relation, so a wrong name reads as "relation not loaded" instead of "no such attribute" | A relation is a public method whose declared return type is a `Relation`, plus the names added with `resolveRelationUsing()`. The set is built once per class, so `isRelation()` is one lookup, and `$model->anything` is a column, an accessor or a relation, or it throws `MissingAttributeException` | A method without a `Relation` return type is not a relation, so eager loading, `#[Touches]` and a property read reject its name. Throw at boot for a method in a model class that declares a `Relation` return type and is not public, and for a relation named like a declared column or accessor. `ModelInspector`, `#[Touches]` and the eager-load name checks read the same list |
| `HasFactory`, `HasBuilder` and `HasCollection` | A model names its factory three times: the trait, the trait's `@use` docblock and `#[UseFactory]`. `HasBuilder` is docblocks only, next to `#[UseEloquentBuilder]`. `HasCollection` is on `Model` already, and a model with its own collection repeats it beside `#[CollectedBy]` | `factory()` is a `Model` method that reads `#[UseFactory]` and throws without it, and `newCollection()` is a `Model` method that reads `#[CollectedBy]`. The analyzer types `factory()`, `query()` and the collection from the three attributes | `CollectionHelper` checks for `Model` where it checks for `HasCollection`. `#[CollectedBy]` is read through `Reflector::classAndTraits()` at each level of its parent walk, here and in `CollectionHelper::findCollectedByClassName()`, so it is no longer ignored on a trait |
| `$appends`, `append()`, `setAppends()`, `mergeAppends()`, `withoutAppends()` | String list away from the accessor; per-instance change to a class fact | `#[Appended]` on the accessor's `Attribute` method. Output that differs per response belongs in a resource | Removes `ModelAppendsRule`. Reject the marker on a method that is not an `Attribute` with a getter |
| `$with`, `$withCount`, and the builder's `without()`, `withOnly()`, `withoutEagerLoad()` and `withoutEagerLoads()` | Queries every caller pays for and cannot see | `with()` and `withCount()` at the query. A model that must always load a relation adds a global scope | `newQueryWithoutRelationships()` is then the same as `newQuery()` and goes |
| `$touches`, `setTouchedRelations()` | String list of relations; per-instance change to a class fact | `#[Touches]` on the relation method | `getTouchedRelations()` and `touches()` stay as reads of the list built once per class, which `BelongsToMany` uses. Reject the marker on a method that does not return a relation. `BelongsToMany::guessInverseRelation()` pluralizes the parent's class name to find the relation to touch on the other side, and misses one with any other name: find it from the related model's `#[Touches]` relations instead |
| A class name stored in a `*_type` column, `Relation::requireMorphMap()` and `enforceMorphMap()`, and the list form of `morphMap()` | Renaming the class breaks the stored rows, `requireMorphMap()` is a process-wide switch, and `morphMap([Post::class, Video::class])` guesses each alias from the model's table name | `#[MorphAlias('post')]` on every model stored in a polymorphic relation. There is no class name fallback and no switch. `morphMap(['alias' => Vendor::class])` stays, with its keys required, as the way to alias a model the application does not own | A duplicate alias throws at boot, between attributes and the map too. It reaches application models used as an activity subject, a notifiable or a tokenable. Removes `buildMorphMapFromModels()`. Rule on `DataConfig::enforceMorphMap()` in `src/data` from its callers |
| `$dispatchesEvents` | One of four ways to react to a model event | An observer with `#[ObservedBy]`, which can dispatch any event class | |
| Query methods called on a model, such as `User::where(...)` and `$user->where(...)` | A catch-all `__call()` that forwards any unknown method to a new query, so a misspelled model method becomes a query builder error | `User::query()->where(...)` | `NoImplicitQueryBuilderCallRule` already reports these and can fix them automatically; run its fixer for the conversion, then remove the forwarding in `Model::__call()` and `__callStatic()`. `increment()`, `decrement()` and their each forms become ordinary public methods, and `__call()` is left with relation resolvers only. `ForwardedModelMethodExtension` and the rule itself are then deleted. The real static shortcuts go in the same pass, so `query()` and `on()` are the only ways in: `Model::all()` becomes `query()->get()`, the static `Model::with()` becomes `query()->with()`, and `onWriteConnection()` becomes `query()->useWritePdo()`. `$user->all()` on an instance returned every row |
| Guessed relation arguments | A wrong guess is a query on a column that does not exist | Every relation method requires its keys and tables: the foreign key on `belongsTo()`, `hasOne()` and `hasMany()`; both keys on `hasOneThrough()` and `hasManyThrough()`; the pivot table and both pivot keys on `belongsToMany()`, `morphToMany()` and `morphedByMany()`; the name on `morphTo()`. Morph relations name their columns and not a prefix: `morphOne(Image::class, 'imageable_type', 'imageable_id')`, the same on `morphMany()`, `morphTo('commentable', 'commentable_type', 'commentable_id')`, and the type column in place of the name on `morphToMany()` and `morphedByMany()`. The relation name is also required on `whereBelongsTo()`, `whereAttachedTo()` and the factory's `has()`, `for()` and `hasAttached()` | Removes `Model::getForeignKey()`, `joiningTable()` and `getMorphs()`. `morphOne()` and `morphMany()` already take the two columns beside the prefix, so the prefix is the second way; on the pivot relations the name is only read to build `{$name}_type` in `MorphToMany`'s constructor. A migration's `morphs('imageable')` stays: it creates two columns and is not a relation argument. The unbounded backtrace in `guessBelongsToManyRelation()` gets a frame limit. `whereAttachedTo()` builds its relation twice, once to check its type and once by name for the condition: with the name required it builds the relation once inside `Relation::noConstraints()` and passes the object to `addRelationCondition()` |
| Guessed table names | A class rename silently changes the table; needs a pluralizer | `$table` on every model | Apply the approved `AGENTS.md` wording below in the same change |
| Guessed factory, policy and resource class names, the `guess...NamesUsing()` hooks and `Factory::useNamespace()` | A rename or a typo silently means no factory, policy or resource | `#[UseFactory]`, `#[UsePolicy]`, `#[UseResource]`, `#[UseResourceCollection]`, and `$model` on the factory | `#[UsePolicy]`, `#[UseResource]` and `#[UseResourceCollection]` are ignored on a trait today: each gains the trait walk (`Reflector::classAndTraits()`; `Gate` calls it directly, since a policy can belong to a class that is not a model). Each keeps its parent rule: the resource attributes read the class alone and `#[UsePolicy]` walks parents only when asked. Rule here on whether a subclass inherits its parent's resource before routing them through `Model::resolveClassAttribute()`, which always walks parents. `#[UseFactory]` stays class-only |
| Extra pivot columns on the default `Pivot`, with `withPivot()`, `withTimestamps()`, `as()`, `AsPivot::getOtherKey()` and a class name passed as the pivot table | Untyped columns listed as strings, two ways to name a custom pivot, and a renamed accessor the analyzer has to track on every relation | The default pivot types its two keys from the related models. A pivot with timestamps or other columns is a declared pivot class passed to `using()`, and the relation selects that class's columns. The pivot is always read as `$model->pivot`, and `getRelatedKey()` replaces `getOtherKey()` | |
| Configurable column names in the Permission package, and its key type switching per instance when tenancy is installed | Names and types decided at runtime cannot be declared | Fixed column names, a team column that always exists, and tenant variants of `Role` and `Permission` selected through `permission.models` | Keep the unique indexes and pivot primary keys conditional on `permission.teams`, so a null team column cannot allow duplicate role names when teams are off |

### After conversion

| Pattern | Why it goes | Replacement |
| --- | --- | --- |
| Models without `#[UseColumns]` | Two read and write paths; types guessed per call | Every model declares its columns. A model without the attribute throws at boot |
| `$casts`, `casts()`, `mergeCasts()`, cast name aliases, unit enums as casts | Replaced by property types | The columns class. `#[Cast]` takes only a cast class name |
| Key type guessing: `getColumnKeyType()`, `shouldBindKeyAsString()`, the value sniffing in `InteractsWithPivotTable::inferKeyType()`, the trait sniffing in `Blueprint::foreignIdFor()` | Guessing | The key column's declared type. The lookup check in `Builder::whereKey()` then reads the declared key column and its `#[Uuid]` or `#[Ulid]` marker in place of `$keyType`, `usesUniqueIds()` and `isValidUniqueId()` |
| `$dateFormat`, `setDateFormat()`, `Date::use()` and its variants, custom date formats in casts | Per-model and process-wide date rules; a custom factory runs on every date | Dates are stored in the connection's format and in UTC, and read as UTC `CarbonImmutable`, whatever the application's default timezone: parse with an explicit UTC zone, and have `freshTimestamp()` create the time in UTC so a save converts nothing. A column with fractional seconds is marked `#[Precision(n)]`, with `n` from 1 to 6; its read accepts fewer digits or none, because PostgreSQL drops trailing zeros. Output formats belong in resources |
| Overridable conversion methods | The model keeps about twenty per-class caches named `$default...` whose only job is to record whether a class overrode an internal method, and reads, writes, hydration and serialization all consult them | The methods in `DECLARED_COLUMN_METHODS`, the date conversion methods, and the internal hydration, serialization, dirty-check, recursion-guard and event-dispatch methods become `final`, after checking real overrides in `src/`, `tests/` and the monorepo. Real hooks such as `newEloquentBuilder()` and `newCollection()` stay open. `HasNode` overrides `fireModelEvent()` and is changed first. Each `$default...` cache goes with the last override it guards. `castAttributeForArray()` still converts an `Arrayable` that only a `fromJson()` override can now return; that branch goes here |
| `$snakeAttributes` | Process-wide switch that renames serialized relation keys and the attribute names of accessors | Relation keys in `toArray()` are always snake case. An accessor or a `hypervel/data` property named `firstName` maps to the declared column `firstName` when there is one, and to `first_name` otherwise. It cannot go earlier: a model with camelCase columns needs the switch off today for its accessors to apply in `toArray()` and for `DataProperty` and `NormalizedModel` to read its columns |
| `getOriginal()` and `getRawOriginal()` reading through `Arr::get()` | `getOriginal('emial')` returns null, a dot reads into an array value, one method returns a value or the whole array depending on its argument, the default duplicates `??`, and `getOriginal()` builds a throwaway model on every call | `getOriginal(string $key)` and `getRawOriginal(string $key)` read one column and throw for a name that is not a declared column. `getOriginals()` and `getRawOriginals()` return the whole array. No default and no dot paths. Settle what a model that is not stored returns from the source callers before fixing the rule |
| Key parameters typed `DateTimeInterface\|Model\|Stringable\|UnitEnum\|float\|int\|string` | A union wider than any declared key | Lookups by primary key (`find()`, `findOrFail()`, the `whereKey()` methods, and `find()` on an Eloquent collection and `ArrayReader`) take `Model\|int\|string`, which also removes `Model::ensureSingleKey()`. A string addresses an int key only in its plain form (`$value === (string) (int) $value`, the rule routes and channels use): `'01'`, `' 1'`, `'1.0'` and `'1e1'` match no row, where `Model::normalizeKeyValue()` reads them all as ints today. Its callers are `whereKey()`, the collection's `find()`, `missingKeys()` and the pivot comparisons; check whether it still needs `BigInteger::parse()` afterwards. Rule on the pivot methods separately: their related key can be another column, and a date is supported there through `ensureDateKeyIsExact()` |
| Write paths that accept an unknown name on a model | `$model->typo = true` became a column in the next `UPDATE` | Every write path rejects a name that is not a column or a set mutator. Check `fill()`, `forceFill()`, `__set()` and `setAttribute()` once every model is declared. `setRawAttributes()` stays open, for aliases and aggregates a query selects |
| Transitional code on the branch: the copy of declared casts onto `$casts`, the `DECLARED_COLUMN_METHODS` boot loop, `SoftDeletes::initializeSoftDeletes()`, the legacy halves of `getAttribute()`, `setAttribute()`, `originalIsEquivalent()` and `castAttributeForArray()` | Only there while both kinds of model exist | Deleted. `originalIsEquivalent()` compares by column kind. Query-time casts from `withCasts()` move to their own property, so hydration checks that property instead of comparing cast arrays; measure hydration before and after, since the branch is 3 to 6 percent slower there |
| Model properties read from migrations by the analyzer | A second source of truth for column types | The columns class. Delete only the parts of the migration reader with no other consumer; `ModuleTableAccessRule`, the schema dump check and table-qualified column checks still use it |

### Analyzer rules

Six are done: `ObjectOffsetAccessRule` (an object used as an array when its class can be extended and does not implement `ArrayAccess`, which PHPStan reports only from level 7), `SoftDeleteMethodRule`, `RemovedMethodRule`, `ExtraArgumentsRule` (arguments beyond a method's parameters, which PHPStan stops counting once the method calls `func_num_args()`), `RouteModelParameterRule` (a model-typed parameter on a route action or channel callback, with the message the runtime rejection gives; it does not follow `Route::controller()` groups or a channel pattern that is not a constant string) and `AllModelSwitchRule` (`withoutEvents()` or `withoutBroadcasting()` called on a model subclass). The rest each land with the code they check, or as soon as the columns they read are declared:

| Rule | What it reports |
| --- | --- |
| Array writes | In the constant array passed to `create()`, `forceCreate()`, `fill()`, `forceFill()`, `update()`, `insert()`, `firstOrCreate()`, `updateOrCreate()` and a factory's `state()` or `definition()`: a key that is not a declared column (or, for `fill()`, not fillable), a value that does not fit the column's write type, and a required column missing from an insert |
| Relation keys | A key argument of `belongsTo()`, `hasMany()` and the other relation methods that is not a declared column of the right model, and two sides whose types differ |
| `where()` values | A value passed to `where()`, `orWhere()`, `whereNot()`, `whereIn()` or `whereNotIn()` that does not fit the declared column. An `Expression` is allowed, null needs a nullable column, and an enum column takes a case, not its raw value |
| `with('relation:columns')` | A column the related model does not declare, and a list that leaves out the key the relation is matched on, which loads nothing |
| Observer methods | A public method on an `#[ObservedBy]` observer that is not a model event name, such as `createing()`. Analysis only, so an observer with a public helper can ignore it with a reason. Also an observer method named `saving`, `creating`, `updating`, `deleting`, `restoring` or `forceDeleting` that can return a value, and a closure given to the model method of the same name whose inferred return type is not void: the model throws for both at runtime |
| Static method through an instance | A static method of `Model` or its concerns called with `->`, such as `$user->observe()` or `$user->query()`: it reads as acting on one model and acts on the class. Count what it reports in `src/` and `tests/` first. `$builder->model->query()` in Scout's `CollectionEngine` is one: it drops a per-instance table or connection that `newQuery()` keeps |

The six finished rules also run on `tests/`, where a one-off run found calls that only a full test run on every database would have shown. The extension ships `tests.neon`, the checks that apply to test code: `RequireExplicitDoubleModeRule`, the six rules, calls to `#[Unsupported]` methods, and `ReportOnlyIdentifiers`, which drops every other identifier, because most of the extension's rules are services and run with any ruleset. `phpstan.tests.neon.dist` includes it, and an application's tests configuration includes it the same way. A new rule that applies to test code is added to `tests.neon` with its identifier, or it never reports there. A rejection test that calls a removed or unsupported form on purpose carries an inline ignore, and every ignore in a test needs a reason, as in `src/`. The native check for a used void result (`method.void`, `staticMethod.void`) joins the list, so `if (! $user->save())` is reported in a test that needs a database service and never runs locally: first find which native rules emit those identifiers under `customRulesetUsed`, and check what they report for arrow functions such as `DB::transaction(fn () => $model->save())`.

## Approved `AGENTS.md` changes

The owner approved these wordings. The removal rule, the PHPStan rule approval, the typed properties example and the missing rows bullet are already in `AGENTS.md`. Apply each of the following in the change that lands its code, not before:

- **Trait hooks** (Code conventions), replacing the current bullet: "**Use attributed Eloquent trait hooks** — In model traits, put `#[Boot]` on a public or protected static method and `#[Initialize]` on a public or protected instance method. The `boot{Trait}` and `initialize{Trait}` names are not supported."
- **Scopes** (Code conventions), replacing the end of the current bullet: "define local Eloquent query scopes as protected methods marked with `#[Scope]`. `scopeFoo()` methods are not supported."
- **Observers** (Code conventions), replacing the second sentence of the current bullet, in step 4: "Register observers with `#[ObservedBy(...)]` on the model, or on the trait for an observer a reusable concern supplies; use `observe()` only for a model you do not own."
- **Test fixtures** (Helper class namespacing): remove the two bullets saying `$table` and explicit foreign keys are not needed, and add "Every model sets `$table`, and every relation names its keys. Eloquent does not derive them."

## Candidates to check

These need a measurement or a design before they can be ruled on. Step 8 rules on them:

- **`loadMissing()` on one model.** It is now how a method says it needs a relation, but it wraps the model in a collection and runs the eager-load machinery even when the relation is loaded. Measure a fast path: return at once when every plain name is loaded, and load one missing plain relation with `getResults()`, keeping `MorphTo` and `inverse()` results the same as `load()`. Nested names, column lists and closures keep the current path.
- **The Eloquent builder's `__call()`.** Every base query method the Eloquent builder does not define goes through it. First make `$passthru` a lookup by lowercase name instead of a list search, then measure whether real forwarding methods for the most used ones are worth it.
- **The relation constraint switch as a flag on the model**, in place of the coroutine context read in every relation constructor. `loadCount()` builds on the caller's own instance, so that path would have to use `newInstance()`, and the explicit `noConstraints()` still needs the context read until its callers change.
- **Accessor object caching.** An accessor that returns an object is cached without being asked, and goes stale when another column changes. Dropping the cache would silently lose `$user->address->lineOne = '...'; $user->save();`, which the docs present as supported. It needs a design that fails loudly.

## Order of work

1. **Sweep for more.** Go through the public surface of `Model` and its concerns, the Eloquent builder, the relations, `Eloquent\Collection` and the factory against "What to look for". Rule each hit in or out and add it to the tables above. This comes first so that the conversion edits each model file once.
2. **The removals that do not depend on models declaring their columns.** Done.
3. **The column markers, then a columns class generator.** First implement every marker and rule the conversion writes (the "With conversion" rows that add something to the columns class), with the old forms still working on models without `#[UseColumns]` until step 6 rejects them. Done: `#[PrimaryKey]`, `#[Fillable]`, `#[Hidden]`, `#[CreatedAt]`, `#[UpdatedAt]` and `#[DeletedAt]`. Next: default values on column properties, `#[Uuid]` and `#[Ulid]`, the casts a type implies (with the `AsCollection` and `AsArrayObject` null fix), `#[Encrypted]` and `#[Hashed]`, and the required-column check on insert. Then the generator: `make:columns {model}` writes a new columns class from the model's live table, using the type table `model:verify-schema` checks with. It is how an agent goes from a migration to a correct columns class, and it speeds up the conversion of framework models that have migrations. It does not edit an existing class. Migrations are not generated from the columns class: a migration is one change in a history and the columns class is the current state, so the two are kept in step by this command and `model:verify-schema`, not derived from each other.
4. **Convert the framework's models** (about 30), package by package. Each model file reaches its final shape in one edit, covering every row of "With conversion": columns class with its markers, `#[UseColumns]`, `$table`, `Attribute` accessors, `#[Scope]`, `#[Boot]` and `#[Initialize]`, explicit relation arguments and class associations, and `query()` before query methods. The six concerns that register an observer with a deferred `observe()` call (two in tenancy, three in passport, Scout's `Searchable`) carry `#[ObservedBy]` on the trait instead. Run `model:verify-schema` against each package's migrations in a test. `ClickHouse\Eloquent\Model` declares `$incrementing` and `$keyType`, which a declared model rejects: drop both there when the ClickHouse models are converted. A ClickHouse table with an empty sorting key (`ORDER BY tuple()`, as in `tests/Integration/ClickHouse/EloquentRelationshipTest.php`) reports no primary key at all, so `model:verify-schema` would report a marked key on it: settle that with the first declared ClickHouse model, which is the first time it can be tested.
5. **Convert the test models** (about 1,540 in 587 files), directory by directory, to the same final shape. Column types come from the schema each test creates, or from the casts and attributes a table-less unit test uses. This is done file by file, not by a scripted rewrite. Tests of removed features are handled as step 5 of "How a removal is done" says.
6. **Reject each "With conversion" pattern** as soon as its last use is gone.
7. **The "After conversion" work**: make `#[UseColumns]` mandatory, delete the legacy paths, make the conversion methods final, apply the date rules, trim the analyzer.
8. **Optimization round for the Eloquent layer.** With the old paths deleted, profile the final code with the method in `docs/agents/performance-audits.md` and fix the hot spots the profile shows. Rule on the four "Candidates to check" here, each from a measurement. It comes at this point because the code is in its final shape and nothing later changes the model's read, write, hydration or serialization paths. Speed in the query layer belongs to steps 11 and 12.
9. **Skeletons and documentation**: convert the skeleton models and every model example in `src/docs/`, and write the declared columns documentation in `src/docs/eloquent.md` and its sibling pages.
10. **Monorepo consumers**, after the branch merges. Known so far: `preventSilentlyDiscardingAttributes()` in `packages/hypervel/tests/Workflow/CreateWorkflowTest.php`, `setVisible()` and `setHidden()` in `packages/hypervel/src/workflow/src/Runtime/ArchiveWorkflowHistory.php`, `Route::model()` in `packages/hypervel/tests/Webhooks/WebhookRoutesTest.php`, the `findOrFail()`, `firstOrFail()` and `sole()` calls in the webhooks and workflow packages (read each to see whether a request relied on the 404), `factory()->count(N)->create()` in five files under `packages/hypervel/tests` (`createMany()`), `->map->only('successes', 'failures')` in `packages/hypervel/tests/Webhooks/WebhookModelScopeTest.php`, and the `Quietly` methods, mostly `saveQuietly()`, in about 65 files of `packages/hypervel/src/workflow` and in the workflow and webhooks tests (`Model::withoutEvents()`), the deferred `observe()` call in `HasWebhookPartition` and `HasWorkflowPartition` (`#[ObservedBy]` on the trait), and the checks of a write's result in `CreateWorkflow` and `ArtifactStore` (`if (! $workflow->save())`) with the workflow and webhooks tests that assert a result or cancel a write from a listener by returning false (`WorkflowObserverTest`, `CreateWorkflowTest`). Unloaded relation reads, attributes that were silently discarded, array access on a model, a model used as a string and model-typed route parameters only show up when the monorepo's tests and analysis run against the branch. A search found no use of `syncWithoutDetaching()`, `toPrettyJson()`, `incrementOrCreate()`, `rawUpdate()`, the `doesntHave()` and `hasMorph()` forms, an observer object, the other model removals or the Passport token properties; `has()` and `firstWhere()` on a query are too common as names to search for and show up in analysis.
11. **Query builder and grammar sweep.** The pass step 1 did for Eloquent, over `Query\Builder`, the grammars, the schema builder and the processors: parameters that take several shapes (including the array form of `where()`), values guessed from PHP types, string forms the analyzer cannot check, work repeated per query that could be decided once, and what the query layer can do once every model declares its columns. List what each grammar avoids or emulates because of the minimum database versions (documented today as MySQL 5.7, PostgreSQL 10, SQLite 3.32 and MariaDB 10.11.11), and propose new minimums to the owner from that; the starting point is MySQL 8.0, PostgreSQL 14 and SQLite 3.35, checking what MySQL 8.4 and PostgreSQL 15 add. Most upstream fixes that still apply land in this layer, so each change here must be a real gain, not tidiness. Findings go through the ideas workflow. Five are already ruled on: remove `take()` and `skip()`, second names for `limit()` and `offset()`, on `Query\Builder` and the `take()` overrides on `HasOneOrMany`, `HasOneOrManyThrough` and `BelongsToMany`, and rename Scout's `Builder::take()` to `limit()` (`RemovedMethodRule` entries); remove `Query\Builder::find()`, a second spelling of `where('id', $id)->first()` that hardcodes the column (`RemovedMethodRule` entry; `DatabaseUserProvider` and `DatabaseQueue` call it), type the `$vector` parameter of the five vector methods `iterable|string` in place of `Collection|Arrayable|array|string`; an unknown operator throws: `where()`, `whereColumn()` and the date methods do `[$value, $operator] = [$operator, '=']` when `invalidOperator()` is true, so `where('votes', '=>', 5)` compiles as `votes = '=>'` and drops the 5, and `whereHas('comments', operator: '=>', count: 3)` reaches the same line. A three-argument call with an unknown operator throws `InvalidArgumentException`; check the same fallback in `having()` and `JoinClause` in that pass, and add no operator enum; and remove `existsOr()` and `doesntExistOr()` from `Query\Builder` and the Eloquent builder's `$passthru`, second spellings of an `if` that return `mixed` (`RemovedMethodRule` entries). Two candidates are decided here from measurements. A query known to match nothing makes no round trip: the simple form is `find()` and `findMany()` returning at once for a value that cannot be a key or an empty list; removing a constant-false where in `Query\Builder` has to respect `orWhere()`, unions, aggregates without `group by`, `beforeQuery()` callbacks and `pretend()`. And `whereInteger()`, added for key lookups, for any `where()` on a declared int column, after checking PostgreSQL's index plan for `int4 = $1::bigint`.
12. **JSON columns as a first-class feature.** Laravel added JSON support onto an ORM built for scalar columns. Review it as a whole: the path syntax and its edge cases on each database (keys with dots or quotes, array indexes), the JSON query methods, partial updates, the SQL each grammar emits and what newer database versions allow (with step 11), JSON indexes in the schema builder, how a JSON column is declared and typed in the columns class (including a typed object or a typed list as the property type, so the analyzer checks the shape without a cast class per column), how the builder's `update(['column->path' => ...])` checks and encodes each kind of value on each database, and the cost of encoding, decoding and dirty checks. Add an analyzer rule that the base column of a path, the part before the first `->`, is a declared column that holds JSON. Findings go through the ideas workflow.
13. **Removals outside the database package**, in their own PR: [their plan](2026-12-24-0640-modernization-outside-database.md).
14. **Benchmarks** of the final code against `0.4`, run once, after steps 11 and 12 so the query layer is in its final shape too: hydration, reads, writes, saves, relation key reads, serialization and query building, for the report to the owner.

## Workflow for each slice

A slice is a significant piece of work: a big or risky change on its own, or several small removals together. Not a handful of files.

1. Implement the slice and verify it (step 7 of "How a removal is done"). Record every new idea for the ORM in `/tmp/claude-columns-bench/ideas.md` as it comes up, and look for them actively.
2. Self-review the whole slice diff and fix what it finds. Read every changed file in full, with the audit rules of the two `AGENTS.md` files in mind, and check each of these:
   - **Siblings:** parallel methods, overrides in other packages (tenancy, permission, ClickHouse), stubs and facade docblocks got the same change.
   - **Leftovers of what was removed:** code paths still reachable, stale comments and docblocks, analyzer support and ignores, docs, config and package requirements. Search `tests/Integration` and `types/` by name: tests that need a database service do not run locally, and `composer analyse` reaches the `types/` fixtures only when its first phase passes.
   - **What depended on changed behavior:** search the tests and callers before changing it. A test that breaks is evidence of a contract, not something to convert.
   - **Bypassed layers:** a write or query that skips the Eloquent builder's guards.
   - **Bugs and edge cases:** null, an empty list, union types and each database, in every new check.
   - **Overengineering and smells:** anything more than the problem needs, special cases piling up, a second way added.
   - **Performance:** work repeated per call or per row, and extra queries.
   - **Worker state:** statics, registrations made while handling a request, `flushState()`.
   - **Analyzer:** every removed form is reported, rules cover forwarded calls, and both analyzer suites ran after the last change.
   - **New ideas** go in the ideas file.

   Run every check again after the last fix, and say in the review request what the self-review found.
3. Request a code review from the peer and loop until signoff.
4. Commit in several commits with bodies, whole files only, then push the branch to the `backup` remote so the work is off this machine.
5. Send the peer the full ideas file for a second opinion. Ask it to do its own source dive for ideas first and include them in its reply. Loop until consensus.
6. Show the owner the agreed ideas in chat as short, simple bullet points, notify them, and wait for their decision.
7. Add the approved ideas to this plan, get a plan review until signoff, and commit the plan.
8. Empty the ideas file: everything in it is now in the plan or dropped.
9. Start the next slice.

## Status

- Done: declared columns, the Sanctum token models, `model:verify-schema`, analyzer types and the `hypervel.modelDeclaration` rule, and every row of the record of finished removals, which includes the model rows and Passport's `AccessToken`.
- Owed for declared columns: user documentation, porting guide entries, and a `DIFFERENCES.md` entry.
- Steps 1 (the sweep) and 2 are done.
- Step 3: the first six markers are done (see step 3). Next step: the value markers of step 3, starting with default values on column properties.
