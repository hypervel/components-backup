# Eloquent declared columns and strict models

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

`#[PrimaryKey]`, `#[Fillable]`, `#[Hidden]`, the timestamp markers inside `TimestampColumns` and the cast implied by `Collection` are part of the remaining work below; the rest of the example is implemented. Until `#[PrimaryKey]` lands, the key is the column `$primaryKey` names.

The rules, all enforced in `ColumnMap::fromClass()` and `HasAttributes::ensureModelSuitsDeclaredColumns()`:

- The columns class extends `Eloquent\Columns`. Properties are public, typed and non-static, and have no default until default values on columns are implemented. A property has one type, or `int|string` for an id that holds either. Dates are `CarbonImmutable`. Enums are backed.
- Markers say what a type cannot: `#[Cast]`, `#[Decimal(scale)]`, `#[DateOnly]`, `#[DatabaseDefault]` (read back after an insert that left it out), `#[DatabaseGenerated]` (never written by the application, read back after every insert and update). `#[Cast]` may not name a type the property type already declares.
- Writes take the declared type exactly. Null needs a nullable column. A name that is not a column, including a JSON path, is rejected unless a set mutator handles it.
- The key column is declared as a non-nullable int or string, and its type is the key type. A pivot may leave it out. A model without a key sets `$primaryKey = null`.
- A model using timestamps or soft deletes declares those columns. Once the timestamp markers land, the marked columns are what make a model use timestamps.
- The model has no `$casts`, `casts()`, `$keyType` or `$refreshes`, and does not override the conversion methods in `DECLARED_COLUMN_METHODS`.
- A database-side value that the application also writes (a trigger rewriting a saved value) is not supported. Either the application normalizes the value or the database owns the column.

Supporting pieces: `model:verify-schema` compares declared columns with the live table and is run from a test with `artisan()`. The analyzer types reads and writes from the columns class, and `hypervel.modelDeclaration` reports a rejected declaration with the message the model would throw.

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

"Now" means the removal does not depend on models declaring their columns. "With conversion" means its fixtures are converted in the same pass that gives each model its columns class, so each model file is edited once. "After conversion" means it needs every model to declare its columns first.

### Done

| Pattern | Why it went | Replacement |
| --- | --- | --- |
| A retrieved model reading a missing attribute as null | A misspelled or unselected column read as null | `MissingAttributeException`, always |
| Attribute and property forms of one setting | Two forms can disagree, and PHP ignores an attribute nothing reads | One form per setting |
| Dynamic `whereFoo()` and `whereFooAndBar()` | A typo becomes a different query | `where('foo', ...)` |
| Dynamic `withFoo()` on `View`, `RedirectResponse` and `Mailable` | A typo creates a new key | `with('foo', $value)` |
| `$visible`, and per-instance `makeHidden()`, `makeVisible()`, `setHidden()`, `setVisible()` and their merge and `If` forms, on models and collections | A second setting for the job `$hidden` does, and a per-instance change to a class fact that cost an `array_flip()` and a diff for every serialized model | `$hidden`, or an API resource when the output depends on the request |
| Dynamic `throughFoo()` and `hasFoo()` | Meaning from a name | `through('foo')->has('bar')` |
| Lazy loading, automatic eager loading and relationship autoloading, with their switches and handlers | A property read that runs a query hides its cost and is a hidden point where the coroutine yields. Allowing it for some models makes a method's behavior depend on how its caller fetched the model. Automatic loading cannot select columns or constrain the load | Reading `$model->relation` never queries. An unloaded relation throws `LazyLoadingViolationException` for every model, also through `isset()`. Load with `with()`, `load()` or `loadMissing()`, or call the relation method |
| Silently discarded attributes in `fill()`, with `preventSilentlyDiscardingAttributes()` and its handler | Input dropped without a word, including the lookup attributes of `firstOrNew()`, `firstOrCreate()` and `updateOrCreate()`, which then created a row that did not match the lookup | Filling an attribute that is not fillable always throws `MassAssignmentException` |
| `Model::__toString()`, with `Stringable`, `CanBeEscapedWhenCastToString` and `escapeWhenCastingToString()` on the model | A model used as a string silently became its JSON, so `"User: $user"` put every visible attribute into a log line or message | `toJson()` in code, `@json` in a template. `Eloquent\Collection` keeps its string conversion |
| `Json::encodeUsing()` and `Json::decodeUsing()` | A process-wide hook that changed how every JSON cast stores and reads its value | A cast class on the column that needs its own encoding |
| JSON path writes on a model instance: `$model->{'options->theme'} = ...`, and a path key in `fill()`, `forceFill()` or the model's `update()` | A path inside a string is a second way to change a typed value, and the analyzer cannot check it | Assign the whole value, or update the path with a query. A path throws: from the failed column check on a declared model, and from a `str_contains()` check in the legacy write path, which goes with that path in step 7. Without the throw the path would be stored as an attribute name and `save()` would compile it as a JSON path update |
| `ArrayAccess` on `Model` | A second way to read and write attributes, which the analyzer types less well | `$model->name`. A `JsonResource` still allows array access to its model until step 13 |
| `setPerPage()` | Per-instance change to a class setting | `paginate($perPage)`, or `$perPage` on the class |
| `Model::push()` and `pushQuietly()` | Saved every loaded relation in turn with no transaction, so a failure partway left some rows written | `DB::transaction()` around explicit `save()` calls |
| `Model::destroy()` and `forceDestroy()` | Loaded each row and deleted it one at a time behind a loosely typed variadic parameter | A query delete, or fetch the models and call `delete()` on each. `forceDelete()` stays on every model and means "delete this row for good", as `Builder::forceDelete()` does: code that handles any model calls it without testing for the trait, which the analyzer could not follow anyway |
| `$observables`, `addObservableEvents()`, `setObservableEvents()` and `removeObservableEvents()` | Custom model event names as strings | A model hook or observer that dispatches a real event class |
| Passport `AccessToken::__get()`, `__isset()` and `__call()` | They forwarded any unknown name to the token model, so a property read could run a query | `id()`, `clientId()`, `userId()`, `scopes()` and `audiences()` for the validated claims, and `token(): ?Token` for the stored row |
| `withDefault()` on relations, with `SupportsDefaultModels` | Returned a made-up unsaved model the analyzer could not see, which broke on the first read of a column it was not given | A relation with no related model is null: `$post->author?->name ?? 'Guest'` |
| `find()` and `findOrFail()` taking a list of keys | One method that returned a model or a collection depending on its argument | `find()` takes one key and throws for a list. `findMany()` takes a list, and `findManyOrFail()` throws naming the missing keys. On the builder, the relations, `ArrayReader` and `Eloquent\Collection` |
| `findOr()`, `firstOr()`, `findOrNew()` and `findSole()` | A callback in either of two positions to do what `??` does, a blank model without its key, and a second spelling | `find($id) ?? ...`, `first() ?? ...`, `find($id) ?? new Post`, `whereKey($id)->sole()` |
| Higher-order builder proxies such as `$query->orWhere->active()` | A property read that added a query clause | `orWhere(fn ($query) => $query->active())` |
| `scopes([...])` | Scopes named by strings | Call the scope method |
| Dynamic factory methods `hasPosts(3)` and `forUser()`, and `trashed()` through `Factory::__call()` | Meaning from a name | `has()` and `for()`. `trashed()` is a real method that throws for a model without soft deletes |
| Factory methods that returned one model or a collection depending on an earlier `count()`, with `createOne()`, `createOneQuietly()`, `makeOne()`, `times()`, the count argument of `Model::factory()` and the `expandRelationshipsByDefault()` switch | The same two-shaped return as `find()`, a second name for `count()`, and a process-wide switch | `create()`, `createQuietly()`, `make()`, `raw()` and `lazy()` build one and throw when a count is set. `createMany()`, `createManyQuietly()`, `makeMany()` and `rawMany()` build many from the count or from records, never an int |
| Soft delete query methods registered as macros on every query, with `Scope::extend()`, local macros and `Builder::onDelete()` | About eight closures registered per query, found by `method_exists()`, and a delete that depended on how the builder was made | Real `Builder` methods that throw for a model without soft deletes. `delete()` soft deletes whenever the model does, and `forceDelete()` removes the row. `$builder->macro()` on an instance throws |
| Loosely typed parameters on `whereKey()` and its siblings, the pivot methods, `whereBelongsTo()`, `whereAttachedTo()`, `whereMorphedTo()`, `withAggregate()`, the `wherePivotIn()` family and the amount of a query's `increment()` | `mixed` that took several shapes, and null that quietly meant "everything" or "nothing" | A real union on each. `attach()`, `toggle()` and `sync()` reject null. An Eloquent collection's `only()` and `except()` take an array, and `diff(null)` and `intersect(null)` are type errors. The builder's `except()` is gone: it was a second name for `whereKeyNot()` |
| Names as separate arguments, and the name-and-callback pair: `with('a', 'b')`, `with('posts', fn ...)`, and the same on `without()`, `withCount()`, `withJoined()`, `load()`, `loadMissing()`, `loadCount()`, `fresh()`, `Model::all()`, a model's `only()`, `except()`, `isDirty()`, `isClean()` and `wasChanged()`, and `Factory::recycle()` | Three ways to pass one list, read through `func_get_args()` on every call | One string or one array. Extra arguments throw, since PHP would drop them without a word |
| `MorphTo::__call()` storing any method the query does not have | A misspelled method was stored and failed later on another query, or never ran | It stores only the query methods it forwards. A scope of one morph target goes in `constrain()` |
| `ofMany()`, `latestOfMany()` and `oldestOfMany()` defaulting their column to `'id'`, and `ofMany()` taking its closure in the aggregate parameter | A hardcoded column name, and one parameter with two meanings | The column is required, and the closure is the `constraint` parameter |
| `BelongsTo::disassociate()`, `HasGlobalScopes::setAllGlobalScopes()` and Passport's `HasApiTokens::token()` | A second spelling, an unused process-wide mutator, and a second name | `dissociate()`, `addGlobalScope()`, `currentAccessToken()` |
| `Model::preventAccessingMissingAttributes()` and its two siblings kept as methods that always throw | A removed method needs no runtime stub once the analyzer names its replacement | `RemovedMethodRule` reports the call |

Found while doing these: two models that touch each other (`$touches` on both sides) recursed forever when a freshly retrieved one was saved, on `0.4` too. `touchOwners()` now remembers the rows a pass has visited, and no longer leaves the owner relation loaded on the saved model. And a relation queried inside another relation's definition ran without its constraints during eager loads and existence queries (upstream fixed only the property form): constraints are now left off only for the model whose relation the framework is building.

### Now

| Pattern | Why it goes | Replacement | Notes |
| --- | --- | --- | --- |
| Route model binding: a model-typed parameter on a controller or broadcast channel callback, `Route::model()` and `Route::bind()`, the `{post:slug}` field form, scoped bindings, `withTrashed()` and `missing()` on a route, `UrlRoutable` with `getRouteKey()`, `getRouteKeyName()`, `resolveRouteBinding()` and its sibling methods, and passing a model to `route()` | A query that runs before the controller, where the controller cannot see it or shape it: no `with()`, no column list, no lock. It is matched by parameter name, and when the controller's name differs from the route's the binding is skipped and the container hands the controller an empty model with no error | The controller takes the route value and queries: `Post::query()->with('author')->find($id) ?? abort(404)`. A child is fetched through its parent's relation, and a soft-deleted row with `withTrashed()` on that query. A channel callback does the same. URLs take the value: `route('posts.show', $post->id)`. Authorizing a fetched model moves from `can:update,post` middleware and `authorizeResource()` to the form request's `authorize()` or the controller; `can:create,App\Models\Post`, which names a class, stays | See "Route model binding removal" below the table |
| `$request->model()`, `modelOrFail()` and `models()` on `FormRequest` (`InteractsWithModels`) | They guess the model class from the input key, `user_id` to `App\Models\User`, take a loosely typed class or closure, and `modelOrFail()` relied on the handler's 404 | Query for the model with the validated input | Nothing in the framework or the monorepo calls them |
| The exception handler turning `ModelNotFoundException`, `RecordNotFoundException` and `RecordsNotFoundException` into a 404 that is never reported | One call covers two cases: a URL that names a row that does not exist, and a row the code needs that is missing. The second is a bug, but the user gets a 404 and nothing is logged | The 404 is written where the request's row is fetched: `Post::query()->find($id) ?? abort(404)`. `abort()` returns `never`, so the result is still typed `Post`. `findOrFail()`, `firstOrFail()` and `sole()` stay and mean "this row must exist": a miss is a reported 500 naming the model and key | Remove the three arms of `Handler::prepareException()` and the three entries in `$internalDontReport`. Convert the framework's controllers and channel callbacks that rely on the conversion. Apply the approved `AGENTS.md` wording below in the same change. No analyzer rule: a controller can rightly need a row to exist, and analysis cannot tell that from a URL lookup |
| `abort_if()` and `abort_unless()`, and a `Response` or `Responsable` as the first argument of `abort()` | Three ways to write one `if`. The two helpers return `void` and the analyzer does not narrow types after them, so a null check written with `abort_if()` leaves the value nullable. `abort()` takes `mixed` and does two different jobs | `abort(int $code, string $message = '', array $headers = [])`, with `$code` documented as `int<400, 599>` so the analyzer reports a code that is not an error status. A condition is an `if`. A ready-made response is `throw new HttpResponseException($response)` | Owner approved. The code stays an int, not an enum: any code from 400 to 599 is valid HTTP, the framework itself sends 419, and every other status in the framework is an int. `Application::abort()`, its contract entry and its `App` facade entry go: the helper is their only caller and throws the exception itself. Precognition calls `abort(204, ...)` in four places (`Precognition`, `helpers.php`, and the two Precognition dispatchers) and `abort()` with a response in `helpers.php`: all five become `throw new HttpResponseException(...)` |

#### Route model binding removal

- **Rejections.** A model-typed parameter on a controller action, or on a channel callback after its first parameter (the user), throws where the signature is first read and names the replacement. Without this the container would build an empty model. An analyzer rule reports the same. `RouteUri::parse()` throws on `{param:field}`. `#[RouteKey]` is deleted and joins `UNSUPPORTED_ATTRIBUTES`.
- **`int` parameters.** When a route value lands on a parameter typed `int`, check it where the action's arguments are resolved: a value that is not a whole number in PHP's int range is a 404, and the action receives an int. Today `NativeInvoker` lets PHP throw a `TypeError`, a 500. Channel callbacks get the same check with a 403: `Broadcaster` runs under strict types, so `int $orderId` fails today even for `'123'`. `RouteActionParameters::$dependencies` must include `int` parameters, or an action with only scalar parameters skips the check. Do not derive a route pattern from the signature. A pattern still lets an out-of-range number through, and would need its own handling of parameter positions, `?int`, union types and an explicit `where()`.
- **Stays.** Enum binding: it runs no query, and a name mismatch already fails because the container cannot build an enum.
- **Authorization.** `Authorize` stops looking its arguments up as route parameters and rejects one that is not a class name, which also ends the quoted string form (`can:view,"text"`). `authorizeResource()` goes.
- **Tenancy.** `{tenant:slug}` picks the tenant field in `PathResolver` and `TenantUrlGenerator`, and `RouteUrlGenerator` uses `bindingFieldFor()` to pick the matching URL default (`tenant:slug`). A per-route tenancy option replaces the field form and must drive both the request lookup and the URL default. `tenancy.resolvers.path.binding_field` stays the default.
- **Goes with it.** `BindingRegistrar` and its container alias; `RouteBinding`; `Router::substituteBindings()`, `substituteImplicitBindingsUsing()` and `softDeletableResources()`; `withTrashed()`, `missing()` and `scoped()` on `PendingResourceRegistration`, and the cached `withTrashed` and binding fields in the route collections; `resolveRouteBindingQuery()` with its overrides in `HasUniqueStringIds`, `HasPermissionPartition` and `HasActivityTenancy`; the `UrlRoutable` methods in `DelegatesToResource` and on `JsonResource`, and its use in `Uri::withQuery()`; Wayfinder's `BindingResolver` and its uses in `Route` and `GenerateCommand`; Passkeys' `Route::bind('passkey', ...)`, which becomes a query in its controllers.
- **Changes.** `ModelNotFoundException` and the analyzer stubs (`Eloquent.stub`, `Routing.stub`, and the entries in `WorkerLifetimes`) type the model as `Model`, not `UrlRoutable`. `make:controller --model` and its six model and nested stubs generate actions that take the key and query.

### With conversion

| Pattern | Why it goes | Replacement | Notes |
| --- | --- | --- | --- |
| `scopeFoo()` | Meaning from a name | Protected method with `#[Scope]` | Framework uses: Telescope, Notifications, Permission. `NoLegacyModelScopesRule` goes once the shared class-level check rejects the name, since the analyzer then reports it |
| `getFooAttribute()` and `setFooAttribute()` | Meaning from a name; scanned by reflection | A method returning `Attribute` | Removes the mutator name cache and the legacy branches of the read and write paths |
| `boot{Trait}()` and `initialize{Trait}()` names | Meaning from a name; breaks when the trait is renamed | `#[Boot]` and `#[Initialize]` | Apply the approved `AGENTS.md` wording below in the same change |
| `$hidden` | String list away from the column; a typo leaks a secret | `#[Hidden]` on the column in the columns class | `getHidden()` stays as a read backed by the column map, for `ModelInspector` and `TinkerCaster`. The serialized column list is built once per class. Hiding a relation is left to resources |
| `$fillable`, `fillable()`, `mergeFillable()` | String list away from the columns; a per-instance change to a class fact; each filled key is searched for in the list | `#[Fillable]` on the column in the columns class, or on the `Attribute` method of a name that only has a set mutator | The fillable names are built once per class, so the check is one lookup. Reject the marker on a `#[DatabaseGenerated]` column and on a method that is not an `Attribute` with a setter |
| `$guarded`, `mergeGuarded()`, `unguard()`, `reguard()`, `unguarded()` | `$guarded` is a second form, and guarding asks the database for the table's columns. The unguard methods are a second way around protection, and every `fill()` reads coroutine context to check for them | `forceFill()` and `forceCreate()`, which assign directly | Factories, `Builder::forceCreate()` and the insert helpers build their models with `forceFill()`. Seeders use `forceCreate()` |
| `$primaryKey`, `$incrementing`, `setKeyName()`, `setIncrementing()`, `setKeyType()` | A string naming a column, and two more settings that follow from that column | `#[PrimaryKey]` on the key column in the columns class. An int key the database does not number is `#[PrimaryKey(incrementing: false)]`; a string key never increments. A model without a key has no marker | Nothing in the framework changes the key name or incrementing per instance. Scout's `RemoveFromSearch` sets the key type on a rebuilt model, which the declared column makes unnecessary. Reject the marker on more than one column, on a nullable column, on a type other than int or string, together with `#[DatabaseDefault]` or `#[DatabaseGenerated]`, and `incrementing: true` on a string key. Without a marked column `getKeyName()` is null: guard the direct uses of it as an array key in `AsPivot` and `Eloquent\Collection`, and give `getQualifiedKeyName()` a clear error. Leaving the marker off is valid for a model without a key, so `model:verify-schema` fails in both directions: a marker the table's primary key does not match, and a single-column primary key with no marker |
| `$timestamps`, the `CREATED_AT`, `UPDATED_AT` and `DELETED_AT` constants, and `$model->timestamps = false` on an instance | The model says it has timestamps and names their columns in one place while the columns class declares them in another, so the two can disagree | `#[CreatedAt]`, `#[UpdatedAt]` and `#[DeletedAt]` on the columns. `TimestampColumns` carries the first two and `SoftDeleteColumns` the third, so a columns class still says `use TimestampColumns;`. A model has timestamps when its columns are marked; one with only a created-at column marks only that | At most one of each per columns class, on a `CarbonImmutable` column that is not `#[DateOnly]`. `#[DeletedAt]` is nullable, and required exactly when the model uses `SoftDeletes`, which stays for its methods. `withoutTimestamps()` is the way to skip them for a call. Removes the per-instance timestamp checks in `AsPivot`. `latest()` and `oldest()` called without a column fall back to a hardcoded `'created_at'`: they throw for a model with no `#[CreatedAt]` column |
| `HasUuids`, `HasUlids`, `HasVersion4Uuids`, `HasUniqueStringIds`, `HasUniqueIds`, `uniqueIds()` and `$usesUniqueIds` | A trait on the model plus a string list of columns says what one marker on the column can say | `#[Uuid]` (version 7; `#[Uuid(version: 4)]` for version 4) or `#[Ulid]` on the column. The value is generated for a new record as the traits do today, including through the builder's inserts and upserts | With `#[PrimaryKey]` the marker means the key does not increment. A custom generator goes in a `creating` hook with `#[PrimaryKey(incrementing: false)]`. The two `newUniqueId()` overrides outside the built-in traits, `HasPermissionPartition` and `HasActivityTenancy`, are replaced by the tenant model variants |
| `#[Cast]` naming a built-in cast the property type already says, such as `#[Cast(AsCollection::class)] public Collection $crew` | The same fact written twice, with nothing checking the two agree | The type implies the cast for `Collection`, `ArrayObject`, `Stringable`, `HtmlString`, `Uri` and `Fluent`. `#[Cast]` stays for custom casts and casts that take parameters | Check a cast class's declared `get()` return type against the property type, at boot and in analysis |
| `$attributes` and `defaults()` | String keys holding stored values, away from the column, and two ways to say one thing. A misspelled key is inserted as a column | A default value on the column property: `public int $votes = 0;` or `public FlightStatus $status = FlightStatus::Pending;`. PHP checks its type at compile time, and its stored form is worked out once per class | A default that has to be computed goes in a `creating` hook. Reject a default together with `#[DatabaseDefault]`, `#[DatabaseGenerated]`, an incrementing `#[PrimaryKey]`, `#[CreatedAt]`, `#[UpdatedAt]`, `#[Uuid]` or `#[Ulid]`. In step 6, reject `$attributes` declared on a subclass. `Model` declares the property itself as its storage, so the check compares the declaring class and cannot be a plain `UNSUPPORTED_PROPERTIES` entry |
| Built-in cast names inside `#[Cast]`, such as `'encrypted'`, `'encrypted:array'` and `'hashed'`, and the `AsEncrypted...` cast classes | Strings the analyzer cannot check, and a cast that hides the value's real type | `#[Encrypted]` beside the column's real type, as in `#[Encrypted] public array $payload;`, and `#[Hashed]` on a string column. `#[Cast]` then takes only a class name | Reject `#[Hashed]` on a type other than string, and `#[Encrypted]` together with `#[PrimaryKey]`, `#[Hashed]` or `#[DatabaseGenerated]` |
| An insert that leaves out a required column | It fails with a different SQL error on each database, and none names the model | The column map lists what an insert must supply: each column that is not nullable, has no default value, and is not `#[DatabaseDefault]`, `#[DatabaseGenerated]`, an incrementing key, a timestamp marker, `#[Uuid]` or `#[Ulid]`. `performInsert()`, after the `creating` hooks, and the builder's `insert()` and `upsert()` check it and name the missing column | A nullable column left out is stored as null, which is what an unset nullable column already reads as |
| Builder writes that skip the column rules: `update()`, `updateFrom()`, `insert()`, `insertOrIgnore()`, `insertGetId()`, `upsert()`, and the extra columns of `increment()` and `decrement()` | A query write takes raw values: no type check, no conversion to the stored form, and `#[DatabaseGenerated]` is not enforced. That is a second, looser write rule | On a declared model these pass each value through the compiled write conversion the model uses. An `Expression` passes through untouched, table qualifiers are stripped, and a JSON path is checked by its base column. `DB::table()` stays the raw way in | Measure first: it is one pass over the values per write. Once builder inserts apply defaults, generated ids, timestamps and conversions, `fillForInsert()` and the `fillAndInsert...()` methods are redundant and go |
| Relation methods found by `method_exists()` on every relation read, with or without a return type | A helper method can be taken for a relation, so a wrong name reads as "relation not loaded" instead of "no such attribute" | A relation is a public method whose declared return type is a `Relation`, plus the names added with `resolveRelationUsing()`. The set is built once per class, so `isRelation()` is one lookup, and `$model->anything` is a column, an accessor or a relation, or it throws `MissingAttributeException` | A method without a `Relation` return type is not a relation, so eager loading, `#[Touches]` and a property read reject its name. Throw at boot for a method in a model class that declares a `Relation` return type and is not public, and for a relation named like a declared column or accessor. `ModelInspector`, `#[Touches]` and the eager-load name checks read the same list |
| `HasFactory` and `HasBuilder` | A model names its factory three times: the trait, the trait's `@use` docblock and `#[UseFactory]`. `HasBuilder` is docblocks only, next to `#[UseEloquentBuilder]` | `factory()` is a `Model` method that reads `#[UseFactory]` and throws without it. The analyzer types `factory()` and `query()` from the two attributes | |
| `$appends`, `append()`, `setAppends()`, `mergeAppends()`, `withoutAppends()` | String list away from the accessor; per-instance change to a class fact | `#[Appended]` on the accessor's `Attribute` method. Output that differs per response belongs in a resource | Removes `ModelAppendsRule`. Reject the marker on a method that is not an `Attribute` with a getter |
| `$with`, `$withCount`, and the builder's `without()`, `withOnly()`, `withoutEagerLoad()` and `withoutEagerLoads()` | Queries every caller pays for and cannot see | `with()` and `withCount()` at the query. A model that must always load a relation adds a global scope | `newQueryWithoutRelationships()` is then the same as `newQuery()` and goes |
| `$touches`, `setTouchedRelations()` | String list of relations; per-instance change to a class fact | `#[Touches]` on the relation method | `getTouchedRelations()` and `touches()` stay as reads of the list built once per class, which `BelongsToMany` uses. Reject the marker on a method that does not return a relation. `BelongsToMany::guessInverseRelation()` pluralizes the parent's class name to find the relation to touch on the other side, and misses one with any other name: find it from the related model's `#[Touches]` relations instead |
| `$dispatchesEvents` | One of four ways to react to a model event | An observer with `#[ObservedBy]`, which can dispatch any event class | |
| Query methods called on a model, such as `User::where(...)` and `$user->where(...)` | A catch-all `__call()` that forwards any unknown method to a new query, so a misspelled model method becomes a query builder error | `User::query()->where(...)` | `NoImplicitQueryBuilderCallRule` already reports these and can fix them automatically; run its fixer for the conversion, then remove the forwarding in `Model::__call()` and `__callStatic()`. `increment()`, `decrement()` and their quiet and each forms become ordinary public methods, and `__call()` is left with relation resolvers only. `ForwardedModelMethodExtension` and the rule itself are then deleted. The real static shortcuts go in the same pass, so `query()` and `on()` are the only ways in: `Model::all()` becomes `query()->get()`, the static `Model::with()` becomes `query()->with()`, and `onWriteConnection()` becomes `query()->useWritePdo()`. `$user->all()` on an instance returned every row |
| Guessed relation arguments | A wrong guess is a query on a column that does not exist | Every relation method requires its keys and tables: the foreign key on `belongsTo()`, `hasOne()` and `hasMany()`; both keys on `hasOneThrough()` and `hasManyThrough()`; the pivot table and both pivot keys on `belongsToMany()`, `morphToMany()` and `morphedByMany()`; the name on `morphTo()`. The relation name is also required on `whereBelongsTo()`, `whereAttachedTo()`, `chaperone()` and the factory's `has()`, `for()` and `hasAttached()` | Removes `Model::getForeignKey()` and `joiningTable()`. `SupportsInverseRelations::getPossibleInverseRelations()` drops its use of the guessed key. The unbounded backtrace in `guessBelongsToManyRelation()` gets a frame limit |
| Guessed table names | A class rename silently changes the table; needs a pluralizer | `$table` on every model | Apply the approved `AGENTS.md` wording below in the same change |
| Guessed factory, policy and resource class names, the `guess...NamesUsing()` hooks and `Factory::useNamespace()` | A rename or a typo silently means no factory, policy or resource | `#[UseFactory]`, `#[UsePolicy]`, `#[UseResource]`, `#[UseResourceCollection]`, and `$model` on the factory | |
| Extra pivot columns on the default `Pivot`, with `withPivot()`, `withTimestamps()`, `as()`, `AsPivot::getOtherKey()` and a class name passed as the pivot table | Untyped columns listed as strings, two ways to name a custom pivot, and a renamed accessor the analyzer has to track on every relation | The default pivot types its two keys from the related models. A pivot with timestamps or other columns is a declared pivot class passed to `using()`, and the relation selects that class's columns. The pivot is always read as `$model->pivot`, and `getRelatedKey()` replaces `getOtherKey()` | |
| Configurable column names in the Permission package, and its key type switching per instance when tenancy is installed | Names and types decided at runtime cannot be declared | Fixed column names, a team column that always exists, and tenant variants of `Role` and `Permission` selected through `permission.models` | Keep the unique indexes and pivot primary keys conditional on `permission.teams`, so a null team column cannot allow duplicate role names when teams are off |

### After conversion

| Pattern | Why it goes | Replacement |
| --- | --- | --- |
| Models without `#[UseColumns]` | Two read and write paths; types guessed per call | Every model declares its columns. A model without the attribute throws at boot |
| `$casts`, `casts()`, `mergeCasts()`, cast name aliases, unit enums as casts | Replaced by property types | The columns class. `#[Cast]` takes only a cast class name |
| Key type guessing: `getColumnKeyType()`, `shouldBindKeyAsString()`, the value sniffing in `InteractsWithPivotTable::inferKeyType()`, the trait sniffing in `Blueprint::foreignIdFor()` | Guessing | The key column's declared type |
| `$dateFormat`, `setDateFormat()`, `Date::use()` and its variants, custom date formats in casts | Per-model and process-wide date rules; a custom factory runs on every date | Dates are stored in the connection's format and in UTC, and read as UTC `CarbonImmutable`, whatever the application's default timezone: parse with an explicit UTC zone, and have `freshTimestamp()` create the time in UTC so a save converts nothing. A column with fractional seconds is marked `#[Precision(n)]`, with `n` from 1 to 6; its read accepts fewer digits or none, because PostgreSQL drops trailing zeros. Output formats belong in resources |
| Overridable conversion methods | The model keeps about twenty per-class caches named `$default...` whose only job is to record whether a class overrode an internal method, and reads, writes, hydration and serialization all consult them | The methods in `DECLARED_COLUMN_METHODS`, the date conversion methods, and the internal hydration, serialization, dirty-check, recursion-guard and event-dispatch methods become `final`, after checking real overrides in `src/`, `tests/` and the monorepo. Real hooks such as `newEloquentBuilder()` and `newCollection()` stay open. `HasNode` overrides `fireModelEvent()` and is changed first. Each `$default...` cache goes with the last override it guards. `castAttributeForArray()` still converts an `Arrayable` that only a `fromJson()` override can now return; that branch goes here |
| `$snakeAttributes` | Process-wide switch that renames serialized relation keys and the attribute names of accessors | Relation keys in `toArray()` are always snake case. An accessor or a `hypervel/data` property named `firstName` maps to the declared column `firstName` when there is one, and to `first_name` otherwise. It cannot go earlier: a model with camelCase columns needs the switch off today for its accessors to apply in `toArray()` and for `DataProperty` and `NormalizedModel` to read its columns |
| Write paths that accept an unknown name on a model | `$model->typo = true` became a column in the next `UPDATE` | Every write path rejects a name that is not a column or a set mutator. Check `fill()`, `forceFill()`, `__set()` and `setAttribute()` once every model is declared. `setRawAttributes()` stays open, for aliases and aggregates a query selects |
| Transitional code on the branch: the copy of declared casts onto `$casts`, the `DECLARED_COLUMN_METHODS` boot loop, `SoftDeletes::initializeSoftDeletes()`, the legacy halves of `getAttribute()`, `setAttribute()`, `originalIsEquivalent()` and `castAttributeForArray()` | Only there while both kinds of model exist | Deleted. `originalIsEquivalent()` compares by column kind. Query-time casts from `withCasts()` move to their own property, so hydration checks that property instead of comparing cast arrays; measure hydration before and after, since the branch is 3 to 6 percent slower there |
| Model properties read from migrations by the analyzer | A second source of truth for column types | The columns class. Delete only the parts of the migration reader with no other consumer; `ModuleTableAccessRule`, the schema dump check and table-qualified column checks still use it |

### Analyzer rules

Four are done: `ObjectOffsetAccessRule` (an object used as an array when its class can be extended and does not implement `ArrayAccess`, which PHPStan reports only from level 7), `SoftDeleteMethodRule`, `RemovedMethodRule` and `ExtraArgumentsRule` (arguments beyond a method's parameters, which PHPStan stops counting once the method calls `func_num_args()`). The rest each land with the code they check, or as soon as the columns they read are declared:

| Rule | What it reports |
| --- | --- |
| Array writes | In the constant array passed to `create()`, `forceCreate()`, `fill()`, `forceFill()`, `update()`, `insert()`, `firstOrCreate()`, `updateOrCreate()` and a factory's `state()` or `definition()`: a key that is not a declared column (or, for `fill()`, not fillable), a value that does not fit the column's write type, and a required column missing from an insert |
| Relation keys | A key argument of `belongsTo()`, `hasMany()` and the other relation methods that is not a declared column of the right model, and two sides whose types differ |
| `where()` values | A value passed to `where()`, `orWhere()`, `whereNot()`, `whereIn()` or `whereNotIn()` that does not fit the declared column. An `Expression` is allowed, null needs a nullable column, and an enum column takes a case, not its raw value |
| `with('relation:columns')` | A column the related model does not declare, and a list that leaves out the key the relation is matched on, which loads nothing |
| Observer methods | A public method on an `#[ObservedBy]` observer that is not a model event name, such as `createing()`. Analysis only, so an observer with a public helper can ignore it with a reason |
| Model-typed request parameters | A model-typed parameter on a controller action, or on a channel callback after the user, with the message the runtime rejection gives |

## Approved `AGENTS.md` changes

The owner approved these wordings. The removal rule, the PHPStan rule approval and the typed properties example are already in `AGENTS.md`. Apply each of the following in the change that lands its code, not before:

- **Trait hooks** (Code conventions), replacing the current bullet: "**Use attributed Eloquent trait hooks** — In model traits, put `#[Boot]` on a public or protected static method and `#[Initialize]` on a public or protected instance method. The `boot{Trait}` and `initialize{Trait}` names are not supported."
- **Scopes** (Code conventions), replacing the end of the current bullet: "define local Eloquent query scopes as protected methods marked with `#[Scope]`. `scopeFoo()` methods are not supported."
- **Test fixtures** (Helper class namespacing): remove the two bullets saying `$table` and explicit foreign keys are not needed, and add "Every model sets `$table`, and every relation names its keys. Eloquent does not derive them."
- **Missing rows** (Code conventions), a new bullet: "**Write the 404 where a requested row is fetched** — When a request names a row that might not exist, use `find($id) ?? abort(404)` or `first() ?? abort(404)`. Use `findOrFail()`, `firstOrFail()` and `sole()` only for a row the code needs to exist. Hypervel does not turn their exception into a 404: a miss is a reported 500."

## Waiting for the owner's decision

Agreed with the peer, but each changes what application code can rely on, so none is implemented until the owner approves it:

- **A model event cannot cancel a write by returning false.** Today a `saving`, `creating`, `updating`, `deleting` or `restoring` listener that returns false quietly stops the write, callers rarely check `save()`'s result, and `Builder::create()` throws that result away and returns an unsaved model. A listener would throw to stop a write. `save()`, `update()`, `delete()`, `forceDelete()`, `restore()` and `touch()` would return `void` and throw on failure. `saveOrFail()`, `updateOrFail()` and `deleteOrFail()` would go, since they only add a transaction and still return false. `saveOrIgnore()` keeps its bool. `HasNode::fireModelEvent()` returns false today and moves into `HasNode::delete()`.
- **A write on a model that is not stored throws.** `update()` returns false and `delete()` returns null without a word. Two are worse: `incrementOrDecrement()` updates every row in the table, and `touch()` inserts a blank row. `update()`, `delete()`, `touch()`, `increment()`, `decrement()`, `refresh()`, `refreshForUpdate()` and their variants would throw `LogicException`; check the callers of `fresh()` before including it.
- **`#[MorphAlias('post')]` is required on every model stored in a polymorphic relation.** A class name stored in a `*_type` column breaks the stored rows when the class is renamed, and `Relation::requireMorphMap()` is a process-wide switch. There would be no class name fallback and no switch, and a duplicate alias would throw at boot. It reaches application models used as an activity subject, a notifiable or a tokenable.

## Candidates to check

These need a measurement or a design before they can be ruled on:

- **`loadMissing()` on one model.** It is now how a method says it needs a relation, but it wraps the model in a collection and runs the eager-load machinery even when the relation is loaded. Measure a fast path: return at once when every plain name is loaded, and load one missing plain relation with `getResults()`, keeping `MorphTo` and `chaperone()` results the same as `load()`. Nested names, column lists and closures keep the current path.
- **The Eloquent builder's `__call()`.** Every base query method the Eloquent builder does not define goes through it. First make `$passthru` a lookup by lowercase name instead of a list search, then measure whether real forwarding methods for the most used ones are worth it.
- **The relation constraint switch as a flag on the model**, in place of the coroutine context read in every relation constructor. `loadCount()` builds on the caller's own instance, so that path would have to use `newInstance()`, and the explicit `noConstraints()` still needs the context read until its callers change.
- **Accessor object caching.** An accessor that returns an object is cached without being asked, and goes stale when another column changes. Dropping the cache would silently lose `$user->address->lineOne = '...'; $user->save();`, which the docs present as supported. It needs a design that fails loudly.

## Order of work

1. **Sweep for more.** Go through the public surface of `Model` and its concerns, the Eloquent builder, the relations, `Eloquent\Collection` and the factory against "What to look for". Rule each hit in or out and add it to the tables above. This comes first so that the conversion edits each model file once.
2. **The "Now" removals**, each finished by the steps above. One slice is left: the request rows (route model binding, `InteractsWithModels`, the handler's 404, `abort()`).
3. **The column markers, then a columns class generator.** First implement every marker and rule the conversion writes (the "With conversion" rows that add something to the columns class), with the old forms still working until step 6 rejects them. Then the generator: `make:columns {model}` writes a new columns class from the model's live table, using the type table `model:verify-schema` checks with. It is how an agent goes from a migration to a correct columns class, and it speeds up the conversion of framework models that have migrations. It does not edit an existing class. Migrations are not generated from the columns class: a migration is one change in a history and the columns class is the current state, so the two are kept in step by this command and `model:verify-schema`, not derived from each other.
4. **Convert the framework's models** (about 30), package by package. Each model file reaches its final shape in one edit, covering every row of "With conversion": columns class with its markers, `#[UseColumns]`, `$table`, `Attribute` accessors, `#[Scope]`, `#[Boot]` and `#[Initialize]`, explicit relation arguments and class associations, and `query()` before query methods. Run `model:verify-schema` against each package's migrations in a test.
5. **Convert the test models** (about 1,540 in 587 files), directory by directory, to the same final shape. Column types come from the schema each test creates, or from the casts and attributes a table-less unit test uses. This is done file by file, not by a scripted rewrite. Tests of removed features are handled as step 5 of "How a removal is done" says.
6. **Reject each "With conversion" pattern** as soon as its last use is gone.
7. **The "After conversion" work**: make `#[UseColumns]` mandatory, delete the legacy paths, make the conversion methods final, apply the date rules, trim the analyzer.
8. **Skeletons and documentation**: convert the skeleton models and every model example in `src/docs/`, and write the declared columns documentation in `src/docs/eloquent.md` and its sibling pages.
9. **Monorepo consumers**, after the branch merges. Known so far: `preventSilentlyDiscardingAttributes()` in `packages/hypervel/tests/Workflow/CreateWorkflowTest.php`, `setVisible()` and `setHidden()` in `packages/hypervel/src/workflow/src/Runtime/ArchiveWorkflowHistory.php`, `Route::model()` in `packages/hypervel/tests/Webhooks/WebhookRoutesTest.php`, `factory()->count(N)->create()` in five files under `packages/hypervel/tests` (`createMany()`), and `->map->only('successes', 'failures')` in `packages/hypervel/tests/Webhooks/WebhookModelScopeTest.php`. Unloaded relation reads, attributes that were silently discarded, array access on a model and a model used as a string only show up when the monorepo's tests run against the branch. A search found no use of the other model removals or of the Passport token properties.
10. **Benchmarks** of the final code against `0.4`: hydration, reads, writes, saves, relation key reads and serialization, for the report to the owner.
11. **Query builder and grammar sweep.** The pass step 1 did for Eloquent, over `Query\Builder`, the grammars, the schema builder and the processors: parameters that take several shapes (including the array form of `where()`), values guessed from PHP types, string forms the analyzer cannot check, work repeated per query that could be decided once, and what the query layer can do once every model declares its columns. List what each grammar avoids or emulates because of the minimum database versions (documented today as MySQL 5.7, PostgreSQL 10, SQLite 3.32 and MariaDB 10.11.11), and propose new minimums to the owner from that; the starting point is MySQL 8.0, PostgreSQL 14 and SQLite 3.35, checking what MySQL 8.4 and PostgreSQL 15 add. Most upstream fixes that still apply land in this layer, so each change here must be a real gain, not tidiness. Findings go through the ideas workflow.
12. **JSON columns as a first-class feature.** Laravel added JSON support onto an ORM built for scalar columns. Review it as a whole: the path syntax and its edge cases on each database (keys with dots or quotes, array indexes), the JSON query methods, partial updates, the SQL each grammar emits and what newer database versions allow (with step 11), JSON indexes in the schema builder, how a JSON column is declared and typed in the columns class (including a typed object or a typed list as the property type, so the analyzer checks the shape without a cast class per column), how the builder's `update(['column->path' => ...])` checks and encodes each kind of value on each database, and the cost of encoding, decoding and dirty checks. Add an analyzer rule that the base column of a path, the part before the first `->`, is a declared column that holds JSON. Findings go through the ideas workflow.
13. **Removals outside the database package**, in their own PR, separate from the database work. Each is finished by the steps in "How a removal is done":
    - **Higher-order collection proxies** such as `$users->each->delete()` and `$users->map->name`, and the property and array forms of view data (`$view->foo = ...`, `$view['foo'] = ...`) beside `with()`.
    - **`data_set()`, `data_fill()`, `data_forget()` and `data_has()`** (owner approved). String-path writers over any mix of arrays and objects; both helper bugs in the first slice of step 2 were here. Arrays use the internal path helper or plain code, and a wildcard write is a `foreach`. `data_get()` stays for data addressed by a path by nature (validation, JSON assertions, config-like input); decide whether it stays public once the collection callers are gone. Check `Fluent::set()`, Saloon's `Fixture` merge keys and Scout's searchable field segments, which take caller keys where `*` is a wildcard today, and `Collection::value()`, the one `data_has()` caller.
    - **Collections take closures, not string keys** (owner approved). `$users->pluck('emial')` on a retrieved model returns `[null]`, because `data_get()` asks `isset()` first; `where('status', 'active')` compares with `==`; and the analyzer checks none of it. Typed closures with `map()`, `filter()`, `keyBy()`, `sortBy()` and the rest replace the string forms, the key-operator-value forms, `pluck()` and the `where*` family, on `Collection`, `LazyCollection`, the `Enumerable` contract and `Arr`. Type the parameters `Closure`, never `callable`: `sortBy('count')` and `sum('max')` name PHP functions, and a leftover string key would be called on each item. Build the method list from every caller of `valueRetriever()`, `operatorForWhere()`, `useAsCallable()` and `data_get()` in `src/collections`. Rule on the forms that take no key (`whereNull()`, `contains($value)`, `unique()`, `sum()`) one by one; `whereInstanceOf()` takes a type and stays. Measure the speed before claiming it. The standing cost: every upstream sync of every ported package brings in calls to convert, which fail loudly.
    - **`Arr`, method by method.** Dot-path access leaves the public surface and becomes an internal helper for config keys, validation paths and translation keys: `get()`, `set()`, `has()`, `hasAll()`, `hasAny()`, `forget()`, `pull()`, `add()`, `push()`, `dot()`, `undot()`. `$data['user']['email']` is checked from the array's shape and fails on a wrong key. Everything PHP does in one call or a short `foreach` goes, including the typed getters, `first()`, `last()`, `every()`, `some()`, `map()`, `where()`, `only()`, `except()`, `mapWithKeys()` and `partition()`. A method stays only when hand-writing it is real logic an agent can get wrong: the starting list is `flatten()`, `collapse()`, `crossJoin()`, `sortRecursive()`, `wrap()`, `join()` and `from()`. `toCssClasses()` and `toCssStyles()` move into the view package. Read each method's callers before ruling on it.
    - **`JsonResource` is not `ArrayAccess`.** `$resource['name']` beside `$resource->name` is the second way removed from models. Removes the offset methods of `DelegatesToResource` and their model branches. A resource over an array reads `$this->resource['key']`.
    - **`optional()`, `Optional` and `object_get()`.** The null-safe operator does the job, and `Optional` forwards property, method and array access loosely. Removes `OptionalExtension` and the subscriber entry.

## Workflow for each slice

A slice is a significant piece of work: a big or risky change on its own, or several small removals together. Not a handful of files.

1. Implement the slice and verify it (step 7 of "How a removal is done"). Record every new idea for the ORM in `/tmp/claude-columns-bench/ideas.md` as it comes up, and look for them actively.
2. Request a code review from the peer and loop until signoff.
3. Commit in several commits with bodies, whole files only, then push the branch to the `backup` remote so the work is off this machine.
4. Send the peer the full ideas file for a second opinion. Ask it to do its own source dive for ideas first and include them in its reply. Loop until consensus.
5. Show the owner the agreed ideas in chat as short, simple bullet points, notify them, and wait for their decision.
6. Add the approved ideas to this plan, get a plan review until signoff, and commit the plan.
7. Empty the ideas file: everything in it is now in the plan or dropped.
8. Start the next slice.

## Status

- Done: declared columns, the Sanctum token models, `model:verify-schema`, analyzer types and the `hypervel.modelDeclaration` rule, and every row of the "Done" table, which includes the model rows and Passport's `AccessToken`.
- Owed for declared columns: user documentation, porting guide entries, and a `DIFFERENCES.md` entry.
- Step 1 (the sweep) is done and its findings are in the tables above. Three of them wait for the owner (see "Waiting for the owner's decision").
- Next step: the request rows of step 2.
