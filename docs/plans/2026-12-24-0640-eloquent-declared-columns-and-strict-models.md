# Eloquent declared columns and strict models

Branch `declared-columns`, worktree `components-modernization`. This plan gives the reasoning, the patterns and the order of the work. It does not list file-by-file edits: the code and its tests are the record of what was done.

## Purpose

Hypervel code is now written mostly by agents. Laravel's Eloquent was shaped for people typing by hand: it guesses names, accepts loose values, offers several ways to say one thing and fails quietly. Each of those is a place where an agent's mistake becomes a bug that no test or analyzer run reports.

The goal is an Eloquent where a model says everything about itself in one typed, checkable place, where every mistake fails loudly at the earliest point (analysis, then boot, then the call), and where there is one way to do each thing. The same work removes the per-call cost of working out what the loose forms meant.

## The rule for removals

**If removing something loses no end capability and only forces a different, better way of doing it, remove it.** These removals need no owner approval and are not costs to report. Bring a removal to the owner only when it takes away something an application can do.

Apply the rule as three questions:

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
- `$perPage`, `$connection`, `$table` and `$timestamps`: typed settings of the class with one form each. `$table` and `$connection` can also change per instance, which is why they are properties and not attributes.
- `$escapeWhenCastingToString`: Blade uses it through `CanBeEscapedWhenCastToString` to escape a model printed in a template.
- The relation name `belongsTo()` reads from a bounded backtrace. The owner rejected passing `__FUNCTION__` as noise.

## Settled design: declared columns

A model names a columns class. The class declares each column as a typed public property, and the type is the column's cast, its nullability and what a write accepts.

```php
use Carbon\CarbonImmutable;
use Hypervel\Database\Eloquent\Attributes\UseColumns;
use Hypervel\Database\Eloquent\Columns;
use Hypervel\Database\Eloquent\Columns\Cast;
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

    #[Cast(AsCollection::class)]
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

`#[PrimaryKey]`, `#[Fillable]` and `#[Hidden]` are part of the remaining work below; the rest of the example is implemented. Until `#[PrimaryKey]` lands, the key is the column `$primaryKey` names.

The rules, all enforced in `ColumnMap::fromClass()` and `HasAttributes::ensureModelSuitsDeclaredColumns()`:

- The columns class extends `Eloquent\Columns`. Properties are public, typed, non-static and have no default. A property has one type, or `int|string` for an id that holds either. Dates are `CarbonImmutable`. Enums are backed.
- Markers say what a type cannot: `#[Cast]`, `#[Decimal(scale)]`, `#[DateOnly]`, `#[DatabaseDefault]` (read back after an insert that left it out), `#[DatabaseGenerated]` (never written by the application, read back after every insert and update). `#[Cast]` may not name a type the property type already declares.
- Writes take the declared type exactly. Null needs a nullable column. A name that is not a column is rejected unless a set mutator or a JSON path into a JSON or cast column handles it.
- The key column is declared as a non-nullable int or string, and its type is the key type. A pivot may leave it out. A model without a key sets `$primaryKey = null`.
- A model using timestamps or soft deletes declares those columns.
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
4. **Fix the analyzer.** Delete the support that pretended the magic exists. Where the runtime rejection would come late, add a rule that reports the old form during analysis.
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
| Lazy loading, automatic eager loading and relationship autoloading, with their switches and handlers | A property read that runs a query hides its cost and is a hidden point where the coroutine yields. Allowing it for some models makes a method's behavior depend on how its caller fetched the model. Automatic loading cannot select columns or constrain the load | Reading `$model->relation` never queries. An unloaded relation throws `LazyLoadingViolationException` for every model, also through `isset()` and array access. Load with `with()`, `load()` or `loadMissing()`, or call the relation method |
| Silently discarded attributes in `fill()`, with `preventSilentlyDiscardingAttributes()` and its handler | Input dropped without a word, including the lookup attributes of `firstOrNew()`, `firstOrCreate()` and `updateOrCreate()`, which then created a row that did not match the lookup | Filling an attribute that is not fillable always throws `MassAssignmentException` |

Found while doing these: two models that touch each other (`$touches` on both sides) recursed forever when a freshly retrieved one was saved, on `0.4` too. `touchOwners()` now remembers the rows a pass has visited, and no longer leaves the owner relation loaded on the saved model. And a relation queried inside another relation's definition ran without its constraints during eager loads and existence queries (upstream fixed only the property form): constraints are now left off only for the model whose relation the framework is building.

### Now

| Pattern | Why it goes | Replacement | Notes |
| --- | --- | --- | --- |
| `$snakeAttributes` | Process-wide switch that renames serialized relation keys and the attribute names of accessors | Always snake case, the current default | Also read by `hypervel/data` in `DataProperty` and `NormalizedModel` |
| Unchecked `$attributes` keys on a declared model | A misspelled default is inserted as a column | Each key must be a declared column the database does not generate; checked in `ensureModelSuitsDeclaredColumns()` | |

### With conversion

| Pattern | Why it goes | Replacement | Notes |
| --- | --- | --- | --- |
| `scopeFoo()` | Meaning from a name | Protected method with `#[Scope]` | Framework uses: Telescope, Notifications, Permission. `NoLegacyModelScopesRule` goes once the shared class-level check rejects the name, since the analyzer then reports it |
| `getFooAttribute()` and `setFooAttribute()` | Meaning from a name; scanned by reflection | A method returning `Attribute` | Removes the mutator name cache and the legacy branches of the read and write paths |
| `boot{Trait}()` and `initialize{Trait}()` names | Meaning from a name; breaks when the trait is renamed | `#[Boot]` and `#[Initialize]` | Apply the approved `AGENTS.md` wording below in the same change |
| `$hidden` | String list away from the column; a typo leaks a secret | `#[Hidden]` on the column in the columns class | `getHidden()` stays as a read backed by the column map, for `ModelInspector` and `TinkerCaster`. The serialized column list is built once per class. Hiding a relation is left to resources |
| `$fillable`, `fillable()`, `mergeFillable()` | String list away from the columns; a per-instance change to a class fact; each filled key is searched for in the list | `#[Fillable]` on the column in the columns class, or on the `Attribute` method of a name that only has a set mutator | The fillable names are built once per class, so the check is one lookup. A JSON path cannot be marked: pass validated input, or use `forceFill()`. Reject the marker on a `#[DatabaseGenerated]` column and on a method that is not an `Attribute` with a setter |
| `$guarded`, `mergeGuarded()`, `unguard()`, `reguard()`, `unguarded()` | `$guarded` is a second form, and guarding asks the database for the table's columns. The unguard methods are a second way around protection, and every `fill()` reads coroutine context to check for them | `forceFill()` and `forceCreate()`, which assign directly | Factories, `Builder::forceCreate()` and the insert helpers build their models with `forceFill()`. Seeders use `forceCreate()` |
| `$primaryKey`, `$incrementing`, `setKeyName()`, `setIncrementing()`, `setKeyType()` | A string naming a column, and two more settings that follow from that column | `#[PrimaryKey]` on the key column in the columns class. An int key the database does not number is `#[PrimaryKey(incrementing: false)]`; a string key never increments. A model without a key has no marker | Nothing in the framework changes the key name or incrementing per instance. Scout's `RemoveFromSearch` sets the key type on a rebuilt model, which the declared column makes unnecessary. Reject the marker on more than one column, on a nullable column, on a type other than int or string, together with `#[DatabaseDefault]` or `#[DatabaseGenerated]`, and `incrementing: true` on a string key. Without a marked column `getKeyName()` is null: guard the direct uses of it as an array key in `AsPivot` and `Eloquent\Collection`, and give `getQualifiedKeyName()`, `destroy()` and `HasUniqueStringIds::uniqueIds()` a clear error. Leaving the marker off is valid for a model without a key, so `model:verify-schema` fails in both directions: a marker the table's primary key does not match, and a single-column primary key with no marker |
| `$appends`, `append()`, `setAppends()`, `mergeAppends()`, `withoutAppends()` | String list away from the accessor; per-instance change to a class fact | `#[Appended]` on the accessor's `Attribute` method. Output that differs per response belongs in a resource | Removes `ModelAppendsRule`. Reject the marker on a method that is not an `Attribute` with a getter |
| `$with`, `$withCount`, and the builder's `without()` and `withOnly()` | Queries every caller pays for and cannot see | `with()` and `withCount()` at the query. A model that must always load a relation adds a global scope | |
| `$touches`, `setTouchedRelations()` | String list of relations; per-instance change to a class fact | `#[Touches]` on the relation method | `getTouchedRelations()` and `touches()` stay as reads of the list built once per class, which `BelongsToMany` uses. Reject the marker on a method that does not return a relation |
| `$dispatchesEvents` | One of four ways to react to a model event | An observer with `#[ObservedBy]`, which can dispatch any event class | |
| Query methods called on a model, such as `User::where(...)` and `$user->where(...)` | A catch-all `__call()` that forwards any unknown method to a new query, so a misspelled model method becomes a query builder error | `User::query()->where(...)` | `NoImplicitQueryBuilderCallRule` already reports these and can fix them automatically; run its fixer for the conversion, then remove the forwarding in `Model::__call()` and `__callStatic()`. `increment()`, `decrement()` and their quiet and each forms become ordinary public methods, and `__call()` is left with relation resolvers only. `ForwardedModelMethodExtension` and the rule itself are then deleted. Check the static `Model::with()` the same way during the sweep |
| Guessed relation arguments | A wrong guess is a query on a column that does not exist | Every relation method requires its keys and tables: the foreign key on `belongsTo()`, `hasOne()` and `hasMany()`; both keys on `hasOneThrough()` and `hasManyThrough()`; the pivot table and both pivot keys on `belongsToMany()`, `morphToMany()` and `morphedByMany()`; the name on `morphTo()` | Removes `Model::getForeignKey()` and `joiningTable()`. `SupportsInverseRelations::getPossibleInverseRelations()` drops its use of the guessed key. The unbounded backtrace in `guessBelongsToManyRelation()` gets a frame limit |
| Guessed table names | A class rename silently changes the table; needs a pluralizer | `$table` on every model | Apply the approved `AGENTS.md` wording below in the same change |
| Guessed factory, policy and resource class names, and the `guess...NamesUsing()` hooks | A rename or a typo silently means no factory, policy or resource | `#[UseFactory]`, `#[UsePolicy]`, `#[UseResource]`, `#[UseResourceCollection]`, and `$model` on the factory | |
| Extra pivot columns on the default `Pivot` | Untyped columns | The default pivot types its two keys from the related models. `withPivot()` columns need a declared pivot class passed to `using()` | |
| Configurable column names in the Permission package, and its key type switching per instance when tenancy is installed | Names and types decided at runtime cannot be declared | Fixed column names, a team column that always exists, and tenant variants of `Role` and `Permission` selected through `permission.models` | Keep the unique indexes and pivot primary keys conditional on `permission.teams`, so a null team column cannot allow duplicate role names when teams are off |

### After conversion

| Pattern | Why it goes | Replacement |
| --- | --- | --- |
| Models without `#[UseColumns]` | Two read and write paths; types guessed per call | Every model declares its columns. A model without the attribute throws at boot |
| `$casts`, `casts()`, `mergeCasts()`, cast name aliases, unit enums as casts | Replaced by property types | The columns class. Cast names survive only inside `#[Cast]` |
| Key type guessing: `getColumnKeyType()`, `shouldBindKeyAsString()`, the value sniffing in `InteractsWithPivotTable::inferKeyType()`, the trait sniffing in `Blueprint::foreignIdFor()` | Guessing | The key column's declared type |
| `$dateFormat`, `setDateFormat()`, `Date::use()` and its variants, custom date formats in casts | Per-model and process-wide date rules; a custom factory runs on every date | Dates are stored in the connection's format and in UTC, and read as UTC `CarbonImmutable`, whatever the application's default timezone: parse with an explicit UTC zone, and have `freshTimestamp()` create the time in UTC so a save converts nothing. A column with fractional seconds is marked `#[Precision(n)]`, with `n` from 1 to 6; its read accepts fewer digits or none, because PostgreSQL drops trailing zeros. Output formats belong in resources |
| Overridable conversion methods | The model keeps about twenty per-class caches named `$default...` whose only job is to record whether a class overrode an internal method, and reads, writes, hydration and serialization all consult them | The methods in `DECLARED_COLUMN_METHODS` and the date conversion methods become `final`, after checking real overrides in `src/`, `tests/` and the monorepo. Each `$default...` cache goes with the last override it guards |
| Transitional code on the branch: the copy of declared casts onto `$casts`, the `DECLARED_COLUMN_METHODS` boot loop, `SoftDeletes::initializeSoftDeletes()`, the legacy halves of `getAttribute()`, `setAttribute()`, `originalIsEquivalent()` and `castAttributeForArray()` | Only there while both kinds of model exist | Deleted. `originalIsEquivalent()` compares by column kind. Query-time casts from `withCasts()` move to their own property, so hydration checks that property instead of comparing cast arrays; measure hydration before and after, since the branch is 3 to 6 percent slower there |
| Model properties read from migrations by the analyzer | A second source of truth for column types | The columns class. Delete only the parts of the migration reader with no other consumer; `ModuleTableAccessRule`, the schema dump check and table-qualified column checks still use it |

## Approved `AGENTS.md` changes

The owner approved these wordings. The removal rule, the PHPStan rule approval and the typed properties example are already in `AGENTS.md`. Apply each of the following in the change that lands its code, not before:

- **Trait hooks** (Code conventions), replacing the current bullet: "**Use attributed Eloquent trait hooks** — In model traits, put `#[Boot]` on a public or protected static method and `#[Initialize]` on a public or protected instance method. The `boot{Trait}` and `initialize{Trait}` names are not supported."
- **Scopes** (Code conventions), replacing the end of the current bullet: "define local Eloquent query scopes as protected methods marked with `#[Scope]`. `scopeFoo()` methods are not supported."
- **Test fixtures** (Helper class namespacing): remove the two bullets saying `$table` and explicit foreign keys are not needed, and add "Every model sets `$table`, and every relation names its keys. Eloquent does not derive them."

## Candidates to check

These match "What to look for" and have not been ruled on. Check each the same way before touching it:

- `Relation::requireMorphMap()`: a process-wide switch, and without a morph map class names are stored in the database, so renaming a class breaks stored rows. Always requiring a map needs a way for a model to name its own alias first.
- `$observables`, `addObservableEvents()`, `setObservableEvents()` and `removeObservableEvents()`: custom model event names as strings. Nothing in the framework calls them; check the monorepo before ruling.

## Order of work

1. **Sweep for more.** Go through the public surface of `Model` and its concerns, the Eloquent builder, the relations, `Eloquent\Collection` and the factory against "What to look for". Rule each hit in or out and add it to the tables above. This comes first so that the conversion edits each model file once.
2. **The "Now" removals**, one at a time, each finished by the steps above.
3. **A columns class generator.** `make:columns {model}` writes a new columns class from the model's live table, using the type table `model:verify-schema` checks with. It is how an agent goes from a migration to a correct columns class, and it speeds up the conversion of framework models that have migrations. It does not edit an existing class.
4. **Convert the framework's models** (about 30), package by package. Each model file reaches its final shape in one edit, covering every row of "With conversion": columns class with its markers, `#[UseColumns]`, `$table`, `Attribute` accessors, `#[Scope]`, `#[Boot]` and `#[Initialize]`, explicit relation arguments and class associations, and `query()` before query methods. Run `model:verify-schema` against each package's migrations in a test.
5. **Convert the test models** (about 1,540 in 587 files), directory by directory, to the same final shape. Column types come from the schema each test creates, or from the casts and attributes a table-less unit test uses. This is done file by file, not by a scripted rewrite. Tests of removed features are handled as step 5 of "How a removal is done" says.
6. **Reject each "With conversion" pattern** as soon as its last use is gone.
7. **The "After conversion" work**: make `#[UseColumns]` mandatory, delete the legacy paths, make the conversion methods final, apply the date rules, trim the analyzer.
8. **Skeletons and documentation**: convert the skeleton models and every model example in `src/docs/`, and write the declared columns documentation in `src/docs/eloquent.md` and its sibling pages.
9. **Monorepo consumers**, after the branch merges. Known so far: `preventSilentlyDiscardingAttributes()` in `packages/hypervel/tests/Workflow/CreateWorkflowTest.php`, and `setVisible()` and `setHidden()` in `packages/hypervel/src/workflow/src/Runtime/ArchiveWorkflowHistory.php`. Unloaded relation reads and attributes that were silently discarded only show up when the monorepo's tests run against the branch.
10. **Benchmarks** of the final code against `0.4`: hydration, reads, writes, saves, relation key reads and serialization, for the report to the owner.

## Workflow for each slice

A slice is a significant piece of work: a big or risky change on its own, or several small removals together. Not a handful of files.

1. Implement the slice and verify it (step 7 of "How a removal is done"). Record every new idea for the ORM in `/tmp/claude-columns-bench/ideas.md` as it comes up, and look for them actively.
2. Request a code review from the peer and loop until signoff.
3. Commit in several commits with bodies, whole files only.
4. Send the peer the full ideas file for a second opinion. Ask it to do its own source dive for ideas first and include them in its reply. Loop until consensus.
5. Show the owner the agreed ideas in chat as short, simple bullet points, notify them, and wait for their decision.
6. Add the approved ideas to this plan, get a plan review until signoff, and commit the plan.
7. Empty the ideas file: everything in it is now in the plan or dropped.
8. Start the next slice.

## Status

- Done: declared columns, the Sanctum token models, `model:verify-schema`, analyzer types and the `hypervel.modelDeclaration` rule, and every row of the "Done" table.
- Owed for declared columns: user documentation, porting guide entries, and a `DIFFERENCES.md` entry.
- Step 1 (the sweep) is done; its findings are in the ideas file until the owner rules on them.
- Next step: the two remaining "Now" rows, then step 3.
