# Database modernization

Follow [Orm delivery](2026-12-24-0640-modernization-orm-delivery.md) for the current sequence and [Orm design](2026-12-24-0640-modernization-orm-design.md) for the public contract. This work list holds shared rules, supporting requirements and the [remaining framework work](#order-of-work). Target `next` and preserve `0.4` as the legacy line.

## The rule for removals

The rule is in `AGENTS.md` ("Remove what only adds a second or looser way"): a removal that loses no end capability needs no owner approval and is not a cost to report. Apply it as four questions:

1. What can an application do with this that it cannot do another supported way? If the answer is "nothing", it goes.
2. Is the other way stricter, more explicit, or checkable by the analyzer? It nearly always is, at the price of a few more characters. Verbosity is not a cost.
3. What does keeping it cost? Count the silent failure modes, the second code path, the per-call work and the analyzer support that pretends the magic exists.
4. Does the other way cost more to run: more queries, a heavier query (an added join, a wider lock, a savepoint or an insert that is left to fail, an index no longer used, a whole column written where part of it was), more rows or columns fetched, more CPU per call or per row, or more memory? Count the queries of both forms. If it does, first look for a design that keeps the strictness without the cost, and get the peer's second opinion on it. Only a cost that is still there after that, and that both agents still think is worth paying, goes to the owner, with what was tried and a recommendation. The same applies to any other change that makes a path slower or heavier.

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

## Column storage and verification

Read with the [row and conversion contract](2026-12-24-0640-modernization-orm-design.md#rows-and-conversion). Only the row declares its columns. Keep one set of storage facts for mapper, generator and schema checks.

- Require an exact declared value type. Reject unknown fields, unresolved markers, conflicting value sources and unused attributes. Check marker location and arguments in source too. Validate backed enum cases including inside collections, decimal scale, key generation and write restrictions. Reject implicit string coercion and untyped bags. Preserve typed codec arguments. Decide permitted encryption combinations by storage kind. Hashed strings, encrypted data and raw bytes are sensitive by default.
- Use immutable UTC dates. Preserve date-only values and fractional precision from 1 to 6, accepting PostgreSQL's omitted trailing zeroes. Format each instant once per operation. Test timezone changes and session settings. Keep output formatting at the boundary.
- Keyless mappings cannot update one stored row by key. A key must be non-nullable and proven unique for the complete enforced identity. Check uniqueness both ways, excluding partial indexes. A column in a composite index alone proves nothing. An integer key increments unless explicitly disabled. A string key never increments. Generate UUID v7 by default, v4 when declared. Canonicalize marked UUIDs to lowercase and ULIDs to uppercase for writes, lookups and matching. Leave plain strings exact. Check tenant token factories.
- Raw binary, binary UUID and binary ULID have separate storage kinds. Require binary bindings and 16 bytes for binary identifiers where the length is known. Normalize streams once. Do not guess from byte length. Use the same conversion for both sides of relations and pivot keys. Check custom binary formats and mapped filters on real databases.
- Generate explicitly named table and row files from schema without overwriting existing files. Keep companion names stable through namespace and factory generation. Ask for a decision on ambiguous storage instead of guessing. Keep migrations independent. Verify storage, scale, nullability, defaults, generated values, timestamps, keys, owner and relationship constraints. Report missing declarations with the proposed source. Check nullable fields with non-null server defaults and explicit null separately. Expose live index information separately from declared facts in inspection commands.
- Preserve server ownership of generated fields. Reject incompatible defaults on generated keys or timestamps. Check missing required inputs after preparation across all insert paths. Do not rely on returning clauses to reflect changes made by an after-insert trigger. A value normalized by both application and server has no reliable single source.
- Verify against real package migrations, including tenant variants. On ClickHouse use an explicit uniqueness capability on the schema grammar. A sorting key does not guarantee uniqueness. Check constant defaults and escaping against the real server before using literals to avoid read-back.

The generator and verifier use `default_literal` from schema inspection. A string means binding it stores the same value as omitting the column. Return null when that cannot be established. Use `#[DefaultValue]` for a reported literal the property can hold and `#[DatabaseDefault]` for other table defaults. Keep `default` as the driver's text or null, including null for MariaDB's bare NULL.

Report whole numbers, fixed decimals, booleans and character literals only on matching column types. PostgreSQL casts must match the column type. Preserve Unicode and decode doubled apostrophes. Return null for SQL-quoted strings containing backslashes. MySQL reports decoded text. Both MySQL and MariaDB can replace characters with `?`, so leave defaults containing `?` to those servers. Only copy floating-point defaults for MySQL and MariaDB `DOUBLE`. The other floating types can lose precision. Generate PHP floats with `Number::toString()` as in parameter binding, independent of PHP precision settings. Fix mistakes in matching these cases. If a case itself proves unsafe, stop and ask the owner to weigh `default_literal` against always reading defaults back. Do not add exclusions.

Declare the driver or URL on each named PDO connection. Require both `read` and `write` or neither so a writer override cannot be silently ignored. An empty array inherits the base settings. Resolve all endpoints once in the connection factory before selection. Use the same effective settings for pooling, Doctor, PHPStan and tenant checks.

One named PDO connection uses one SQL dialect, including `::read` and `::write`. A MySQL timeout hint sent to a MariaDB reader is silently ignored. Reject an endpoint that changes the driver through its settings or URL. Name both drivers and direct callers to separate named connections. Custom drivers own their routing. See [driver registration](#database-drivers).

Versions may differ. Check the driver against the database type advertised in each MySQL or MariaDB handshake and enforce the minimum versions on `next`. A proxy must advertise the backend’s database type because the connector sees only the greeting. Use the configured dialect without repeated server detection.

### Reusing declared column conversions

- Decode expensive fields on access. Keep repeated reads local to one operation, then release large values before I/O. Even caching only the last model per coroutine raised peak heap over idle from 6.3 to 27 MiB for 40 waiting requests with a 63 KB JSON field. Never retain customer data in a shared conversion cache.
- Test optional keys, malformed data, decoded scalars and nullable JSON null across reads and export. Leave SQL null and generic decoding distinct. Include array objects and collections. Never share Carbon instances across reads, as locale and settings remain mutable.
- Use the [conversion criteria](2026-12-24-0640-modernization-orm-design.md#integration-and-checks) for a possible repeated-read diagnostic. Compare server projection costs in step 12.

## How a removal is done

Every removal is finished only when all of these are done:

1. **Find every consumer.** Search `src/`, `tests/`, the PHPStan extension, `src/docs/`, the skeletons, and the monorepo's `apps/`, `packages/hypervel/` and `packages/hypervel-dev/`. Search for wrappers and string references, not only direct calls.
2. **Confirm the replacement covers each supported use, and what it costs.** Report lost capabilities with alternatives and a recommendation. Compare database statement counts and load under the removal rule.
3. **Remove the machinery.** Rely on native failures where sufficient. Reject unsupported forms that PHP could silently accept in the existing declaration or call checks. Name the replacement.
4. **Fix the analyzer.** Delete the support that pretended the magic exists. Add each removed method, or removed family of dynamic methods, to `RemovedMethodRule` with its replacement: removed methods keep no runtime stub. A form removed from a method that stays, such as names passed as separate arguments, is rejected with a `func_num_args()` guard, which `ExtraArgumentsRule` reports. Where another runtime rejection would come late, add a rule that reports the old form during analysis.
5. **Convert the tests.** Preserve coverage of supported behavior using its replacement. Replace tests of a removed feature with tests of the rejection. Never loosen an assertion to make a conversion pass.
6. **Document the supported API.** Follow the [public documentation guide](../agents/public-documentation.md). Explain non-obvious constraints where the code enforces them.
7. **Measure hot paths.** When a read, write, hydration or serialization path changes, benchmark it with the method in `docs/agents/performance-audits.md`, under the owner's standing idle-machine confirmation through the Orm merge unless withdrawn. Confirm again for unrelated work. Measure memory too when the change alters what a model, a row or a class keeps.

## Analyzer and package checks

- Apply the [Orm rules](2026-12-24-0640-modernization-orm-design.md#integration-and-checks) to application and test code. Check known argument shapes, relation targets and key storage, unsupported operations, access to undeclared fields including optional reads, and aliases that would replace declared fields. Remove the old model property reader and forwarding extensions. Keep migration facts used for schema dumps, table access and modules. Resolve names from local string literals in `SchemaAggregator`. Report unknown tables at the consumer instead of silently losing all known tables.
- Check test diagnostics in the actual test configuration. Include applicable identifiers in `tests.neon` and verify native void-result diagnostics on real callers, including arrow functions. Explain intentional ignores locally. Retain useful checks for dropped arguments, unsupported calls and object offset access.
- Test replacements with package migrations unless a schema difference is the subject. Migrate fixture behavior individually. Keep schema, code conventions and testing guides consistent with the new names, mapping, query filters, effects and explicit link keys.
- Check aliases and related types in Data, Pennant, Sanctum, notifications, Passkeys and Activity Log. A boot-time map must understand stored aliases before any target is loaded. Keep classes in application code and stable aliases in the database. Reject conflicting, numeric and class-name aliases. Cover open wildcard discovery, nested queries, nulls, counts, soft-delete modes and later execution in another context.
- Inspect package guard and owner checks, including stock classes on owned tables, tenant roots and central clients that intentionally have no owner. Avoid property guessing. Use fixed Permission names and a team column, with unique indexes and pivot keys conditional on teams. Declare guard names once via `#[GuardName(...)]` where applicable and default them on creation. Keep roles and permissions' stored guard. Avoid partial cached permissions.
- Require explicit implementation of application-specific Passkey names and OIDC claims. Check all configured Passport credential mappings for inherited grant fields. Preserve UUID client keys, validate stateless registration inputs before issuance and filter fields removed before lookup. Check MCP extensions and write listeners. Packages extending another package's data own a linked table. Check factory, policy and resource selection without class-name guesses.
- Verify AI conversation writes through mapped conversions against the configured connection, including typed usage data. Keep one decode per output including Vercel and AG-UI. Check Saloon refresh failure without a second provider call. Verify explicit timestamps on remember-token changes. Scout removes by keys directly across all engines, including computed search keys. Check real paths through Data, resources, debugging and Sentry for accidental reads or output.

## Database testing

Deliver with [migration tracking](#migration-integrity) in PR 1. Update the testing guide, application examples and CI together.

- **One command for all four databases.** Before the next database review, extend the single-driver runner in `bin/run-database-tests.sh` to run SQLite, PostgreSQL, MySQL and MariaDB using the CI runtime. Keep targeted runs. Give each run its own Compose project, network and storage. Require no host ports, shared databases or implicit local environment. Check client tools, writable paths, file ownership, exit codes and cleanup after failure. Exercise portable package tests outside those suites on MySQL and PostgreSQL too. Add cases to regular coverage where the results justify it. Avoid a blanket expansion of nightly runs.
- **One worker database per physical target.** Share provisioning between Testbench and the parallel testing provider. Today a cold PostgreSQL worker can retry creation from the missing suffixed database. Connect through the base database and create only on confirmed absence. Never drop on a generic connection error. Use the existing parallel configuration to assign names before first use. Match aliases of the same target without duplicate probes, suffixes or purges. Keep separate Testbench targets independent. Check provider present and absent, config changes, runner flags, hooks, migration failures, reuse and teardown.
- **Reliable setup.** Check migration and seed command results before recording success or entering the test. A prohibited `migrate:fresh` currently leaves `migrated` true without a schema. Run per-test setup after each reset, including the first build. Keep actual truncation hooks tied to truncation. Cover rollback and truncation on different connections in the same test, including initial seeding, partial failure and cleanup.
- **Assertions describe one target and one row.** Loop explicitly for several. Require an integer count. Replace `assertDatabaseEmpty()` with a zero count and `assertModelExists()` and `assertModelMissing()` with `assertDatabaseHas()` and `assertDatabaseMissing()`. Never let assertion data override an instance's key. Reject such input in both directions. Require soft-delete support on model targets. Honor explicit connection and deletion column arguments, deriving omitted values from the model. Keep raw table assertions. Count queries by logical connection across leases and purges, distinguishing explicit read and write names. An omitted name counts all connections. In PR 5, apply the row map to comparisons as on writes, including binary IDs, enums, UTC dates, booleans and decimals. Check names in analysis. Replace the model-specific path in PR 6. A negative assertion must never pass because a value was encoded differently.
- **One typed reset policy per connection.** Replace interacting traits with rollback for ordinary tests, truncation for real commits or concurrent access and schema rebuilds for DDL. Separate schema definition from per-test data. Reuse a stable schema per class and worker where measured. Cover application and Testbench setup, changed migrations, SQLite memory databases, identity sequences, triggers, foreign keys and multiple connections. Avoid blanket cascading truncation. Report the test, connection and required mode on broken isolation.
- **Measure before optimizing.** Separate boot, commands, schema work, test body and teardown on representative slow classes. Compare direct schema setup with repeated migrations, and bounded tmpfs with disk at equal durability on MySQL and MariaDB. Check existing profiling tools before adding instrumentation. Change garbage collection or transaction handoff only for measured gains. Never carry stale connections or transaction state across tests.
- **SQL diagnostics for agents.** Scope `captureQueries(fn () => …)` and query-count assertions to the action under test. The existing listener runs until teardown. Use query events only during capture, isolate concurrent work and clean up on exceptions. Return structured counts, repeated statement shapes, call sites and available database time. Omit bindings and literal values. Show the same breakdown on count failures. Support plain PHPUnit. Check existing tooling for access without editing a test before considering a CLI flag.
  - Compare small and large fixtures in the test to distinguish per-row queries from expected batching. Use `explain()` with representative data. Neither fixture timings nor scans of tiny tables justify a performance assertion.

## Migration integrity

- Require `up()` and declare `down()` through a reversible migration contract. Today a missing method can still leave a migration marked applied or rolled back. Reject an unsupported direction before changing its record, including in rollback and reset. Apply the same checks in previews. Update stubs and existing migrations together.
- In the application skeleton and first-party repositories, use a plain `git diff` from the merge base with the target branch to fail PR checks on unauthorized changes to shipped migrations. Account for approved pruning and schema dumps. Report missing applied files in `migrate:status` and Doctor only when the available paths and packages cover the history being checked. Keep this diagnostic separate from deployment. Never rerun old migration PHP to derive SQL or store file hashes in the database.
- Index applied and skipped names once in `pendingMigrations()` and preserve file order. In status, use `getMigrationBatches()` for both membership and batch numbers to avoid a second query.

## Query and model fixes

- Remove the SQL builder's `delete($id)` shorthand. Reject surplus delete arguments. Never let a discarded ID turn a single-row operation into a bulk delete. Reject unknown explicit operators in predicates, joins, column and date comparisons and having clauses instead of silently dropping the value. Include mapped relationship counts.
- Accept `iterable` list inputs for `whereIn()`, `whereIntegerInRaw()`, their variants and `inOrderOf()`. Align `DatabaseUserProvider::retrieveByCredentials()`. Restrict `increment()` and `decrement()` amounts to `int`, `float` or numeric string.
- Give range predicates two explicit bounds. Require flat lists for scalar membership. Reject nested values instead of unwrapping singleton arrays or silently losing values through `flattenValue()` or binding cleanup. Convert `DatePeriod` callers to endpoints. Cover positive and negative forms, column bounds, `having`, joins and pivot reads and writes. Preserve subqueries and real composite ClickHouse operands. Consume lists once, including repeated iterator keys, and measure removal of the extra pivot scan.
- Preserve predicates through forced deletion and joined pruning. Check both selection and deletion on MySQL and MariaDB with owner and soft-delete constraints applied exactly once. Use the same selected keys for both.
- Preflight writer lookups needed for server values before insert, including related inserts. Keep keyless inserts when no lookup is needed. Check server-generated fields on an explicit refresh after soft delete.
- Check stored identity and role on grouped loads, duplicates and aggregate matching. Preserve alternate keys, typed results and stable ordering. Shared IDs from different tables, sources or owners must stay distinct. Avoid reconstructing a writable query from arbitrary rows.
- Consume morph filters as lists so repeated iterator keys lose no models. Capture chunk and lazy cursors before user code can alter a page. Preserve early exit without a cursor.
- Give `each()` and `eachById()` one zero-based position per item delivered across all chunks. Changing the chunk size must not repeat positions or expose collection keys. Cover table and model queries, many-to-many and through relations, rekeyed results and early exit.
- Calling `cursor()` leaves a wildcard on the query, so a later `get(['id'])` reads every column. Keep the default projection local to execution in both the base and ClickHouse builders. Preserve deferred, one-shot `beforeQuery` callbacks, their explicit selections across iterations and live row callbacks. Avoid cloning on every iteration.
- Default `mask_bindings_in_exception_messages` to true in connection and application defaults, including ClickHouse. Query failures otherwise copy bound values into logs and failed jobs. Keep explicit debugging access and the configuration override. Driver messages and literal SQL can still contain values.
- Skip unnecessary touched-owner reads only when effects allow. Verify each touch and measure ordinary owners. Keep numeric increments atomic, reject generated and nonnumeric targets and use exact decimal arithmetic without float conversion.

## Write and hydration changes

- **Bulk inserts and upserts, before pivot batching.** The grammar takes names from row one, so sorting rows with different columns can store a value under the wrong name. Prepare `insert`, `insertOrIgnore`, both returning forms and `upsert` together. Distinguish a list of rows from a row with an array value. Check exact keys against the first row while preparing bindings, reorder only where needed and reject mismatches before SQL. Preserve distinct keys like `1` and `'01'`, expression positions and binding order. Measure aligned, shuffled, narrow and wide batches.
  - Reject an explicit empty update list in both builders before adding timestamps. It can turn an upsert into a plain insert that returns 1 for many rows, or update only the timestamp on conflict. Keep omitted updates distinct. Point callers to `insert()` or, when ignoring errors is intended, `insertOrIgnore()`.
- Use [row hydration](2026-12-24-0640-modernization-orm-design.md#rows-and-conversion) for stored snapshots. Keep fixture authority separate, avoid intermediate instances and check the source before rehydrating. Preserve the physical target and role across Tenancy, Permission, cache, Scout and ClickHouse.

## Relation checks

- Use the same target check during key extraction for filters, aggregates, writes and pivot inputs. Verify the declared type, table before aliasing, key compatibility, owner, connection and role without a second pass or query. Cover alternate keys, mixed lists and wrong targets with the same ID. Reject mismatches before writing, including new inputs. Use the target's conversion.
- Check declared link fields and morph targets in PHPStan, including named arguments and OR forms. Keep the type constraint on polymorphic filters. Reject unsupported direct aggregates. Test scopes on joined and through reads as well as ordinary loads.
- Exercise pivot links with mixed payloads, duplicate iterator keys, shared attributes and per-link conflicts, failures partway through, batching limits and exactly one touch. Include tenant pivots. Verify the [relationship contract](2026-12-24-0640-modernization-orm-design.md#relationships) under concurrent writes.

## Database drivers

With [typed config](2026-12-24-0640-modernization-outside-database.md#later-plans), replace `DB::extend()` callbacks with one boot registration keyed by driver. A connection named `clickhouse` can currently select that resolver even when its driver is MySQL. Use a narrow driver contract to create connections. Keep shared behavior on `Connection`. Check named overrides, PDO resolvers, pools, CLI and non-PDO drivers before migrating callers.

- Represent the connection name, selected role, split and effective endpoints together. Reuse `ConnectionName` so a check on `::read` cannot silently inspect the writer. Convert consumers once. Preserve ClickHouse’s read fallback and explicit reader routing.
- Put fixed statement binding limits on the driver. Remove the per-handle cache and resets in `PdoConnection` after checking custom drivers for actual handle-dependent limits.

## Nested set types

During the switch, type the node operations, relationship targets and results with the minimum contract callers need. A trait cannot be a PHPStan template bound. Check the names `NodeQuery`, `NodeCollection` and Scout’s `SearchQuery` where these types survive.

## Candidates to check

Measure applicable candidates during core and consumer work. Keep additional machinery only for a demonstrated benefit.

- **Transaction bookkeeping, step 11.** Even a commit with no callbacks builds and scans several collections. Benchmark ordered arrays in `DatabaseTransactionsManager` for plain, nested and interleaved connections, including rollback and allocations. Keep the collection inspection APIs. Preserve callback order, selection of the latest applicable transaction across connections, test wrapper exclusions, coroutine ownership and cancellation. Keep the change only if the measurements justify it.
- Measure skipping already loaded links, especially single-row requests. Keep the same matching, missing-target and nesting rules as batch loading.
- Check PHPStan coverage of package traits in real hosts. A fixture outside the analyzed paths does not cover the trait. Try composite hosts in the same run and count real findings before adding permanent coverage.
- Measure batched related inserts on drivers returning keys and defaults. Check ordering, generated IDs, listener dependencies, transaction behavior and statement limits. MySQL's first insert ID cannot prove subsequent IDs. Preserve per-row semantics.
- **Indexed date filters, step 11.** Compare query plans for `whereDate()`, the `whereToday` family and `whereYear()` against bounds on the column itself. A function on the column can force a scan. Use ranges only where the declared storage, time zone and comparison preserve the same calendar results. Check boundaries on each driver. Keep raw table queries unchanged. SQLite text with an offset can fall on a different day under a string comparison.

## Schema at the consumer switch

In PR 6 remove `foreignIdFor()`, `foreignUuidFor()`, `foreignUlidFor()`, `dropForeignIdFor()` and `dropConstrainedForeignIdFor()` with their model dependency. Update callers, ClickHouse overrides and the PHPStan schema reader, including `SchemaAggregator::getForeignModel()`. Use explicit column types and references.

## Order of work

Complete the [six PRs](2026-12-24-0640-modernization-orm-delivery.md#pr-sequence) first. The following numbers identify the remaining steps shared with the framework and container plans.

10. **Distribution.** Complete [package registration and distribution](2026-12-24-0640-modernization-outside-database.md#package-registration). Switch Composer requirements and path repositories together. Coordinate changes to package scripts, aliases, versions and release workflows without publishing over the legacy line. Get approval for any changes to protected stack guides.
11. **SQL and schema sweep.** Review the remaining query, grammar, processor and schema APIs against the [removal rule](#the-rule-for-removals). Use the supported database versions on `next`. Check how each change affects SQL, static analysis and future upstream updates. Keep a single explicit form.
    - Remove `take()` and `skip()` in favor of `limit()` and `offset()`, including Scout. Remove raw builder `find()` with its hardcoded ID, `existsOr()` and `doesntExistOr()`. Check DatabaseUserProvider and DatabaseQueue. Type vector inputs as `iterable|string`. Report removed calls in analysis. Assess renaming the base builders to `TableQuery` and `SchemaBuilder` across contracts and drivers.
    - Move `references()` to every column type. Use explicit types and tables for foreign keys. Remove `foreignId()`, `foreignUuid()`, `foreignUlid()`, `ForeignIdColumnDefinition`, `constrained()` and `dropConstrainedForeignId()`. Keep `foreign()` for existing and composite columns. Reject unknown constraint modifiers. Use explicit action methods including set-default on delete and update. Remove string action setters and aliases `nullableTimestamps()`, `nullableTimestampsTz()`, `dropTimestampsTz()`, `dropSoftDeletesTz()`, `integerIncrements()`, `innoDb()` and `from()` for `startingValue()`. Keep fixed definitions and datetime variants for MySQL dates beyond 2038.
    - Thread the blueprint through definition creation, rebuilds and custom grammars. Mark unsupported ClickHouse constraints explicitly. Update migrations, stubs, skeletons, testing fixtures, `TenancyBlueprints`, schema analysis and code conventions together. Use the approved code conventions wording “`uuid()` / `uuidMorphs()` for UUIDs”. Keep generated columns nullable unless specified. Reject non-null generated columns on MariaDB.
    - Keep explicit morph types and `morphs()`, `nullableMorphs()`, `morphKey()` for application-defined keys. Replace static morph defaults with `database.morph_key_type`. Update Tenancy validation and factories, analysis, WebhookMigration and KafkaRecords together. Assess the other default length and precision switches, nullable morph aliases, `bigIncrements()` versus `id()`, Pennant's binary comparisons versus exact collations, and SQLite decimal scale and JSON affinity including schema dumps and native JSON flags.
    - Measure index use for PostgreSQL integer bindings and date filters. Check empty-result shortcuts against OR, unions, aggregates, callbacks and pretend mode. Compare duplicate column detection with and without inspecting empty results, including all plain object and array fetch paths. Evaluate CTEs, ordering forms, reporting ambiguous OR chains, typed base projections and static table inference without a runtime dependency on Orm. Check MySQL and MariaDB conflict handling before relying on ignored inserts. Never suppress unrelated failures.
    - Keep [predicate and write intent](2026-12-24-0640-modernization-orm-design.md#writes-and-effects) intact. Reject joins and limits that would disappear inside predicate groups. Verify the SQL layer independently.
    - **Schema modifiers.** Replace magic `ColumnDefinition` calls with typed chained methods. Keep omitted defaults distinct from explicit `DEFAULT NULL`. Give each modifier one spelling.
    - **Typed schema inspection.** Replace repeated array shapes for columns, indexes and foreign keys with one readonly record per result type so processors and callers share the same checked fields. Construct records in the processors without a second mapping pass. Preserve driver-specific schema rebuild data separately from the public result. Convert custom driver guidance, builders, facades, consumers (including generators, schema verification, tenancy and private packages), analysis and tests together. Verify the public results and schema changes on each driver, including ClickHouse where applicable.
12. **JSON columns as a first-class feature.** Review it as a whole: the path syntax and its edge cases on each database (keys with dots or quotes, array indexes), the JSON query methods, partial updates, the SQL each grammar emits and what newer database versions allow (with step 11), JSON indexes in the schema builder, how the builder's `update(['column->path' => ...])` checks and encodes each kind of value on each database, and the cost of encoding, decoding and selecting only needed keys, including server CPU. Decide whether every JSON write uses `JSON_UNESCAPED_UNICODE`: `json:unicode` and `Json::encodeUsing()` are gone, both forms decode to the same value, and JSON column types store UTF-8 either way, so only a text column in a legacy character set needs escaping. Add an analyzer rule that the base column of a path, the part before the first `->`, is a declared column that holds JSON. Findings go through the ideas workflow.
    - **Typed JSON documents.** Investigate lazy conversion to a declared readonly object or list of typed objects. Check the shape on read and write without a custom cast per column. Keep ordinary JSON paths intact. For example, `OrderSettings` reads `{"theme":"dark"}` directly, so the query builder can still select `settings->theme` and PHPStan can check `$order->settings->theme`. If a column needs to distinguish several document types, use a stable tag mapped to a closed set of declared types. Reject unknown tags. Never store or resolve PHP class names from document data.
13. **Framework modernization outside the database package.** Follow the [framework plan](2026-12-24-0640-modernization-outside-database.md) in coherent PRs separate from the ORM work. It links to subsystem plans, including the [service container](2026-12-24-0640-modernization-container.md).
14. **Final benchmarks.** Compare the finished implementation with `0.4` and optimized Active Record on the [same workloads](2026-12-24-0640-modernization-orm-benchmarks.md). Report query building, reads, writes, hydration, relations, serialization and retained memory in a table for the owner.
15. **PHPStan level 10 in CI** once framework modernization is complete. Recheck remaining ignores across packages using the slice workflow below.

## Workflow for each slice

Group smaller changes into coherent slices. Both `claude-modernization` and `gemini-modernization` review each plan revision and implementation slice before commit. Both take part in every ideas round.

1. Implement the slice and verify it. Record every new idea for the ORM or the wider framework in your own temporary ideas file as it comes up, and look for them actively. Use PHPStan level 10 to find issues as each package changes. Passing level 10 is required only at step 15. Group existing ignores by cause. Fix misleading APIs and inference at the source. Keep justified exceptions local with a reason. Avoid runtime work, unchecked annotations or broader exclusions to silence diagnostics. Skip type-only rewrites of code scheduled for removal.
2. Self-review the whole slice diff and fix what it finds. Check each of these:
   - **Siblings:** parallel methods, overrides in other packages (tenancy, permission, ClickHouse), stubs and facade docblocks got the same change.
   - **Leftovers of what was removed:** code paths still reachable, stale comments and docblocks, analyzer support and ignores, docs, config and package requirements. Search `tests/Integration` and `types/` by name. Local runs can miss service-dependent tests such as ClickHouse and type fixtures outside the selected checks.
   - **Dependencies:** check affected callers and tests before changing behavior. A broken test can reveal a contract.
   - **Bypassed layers:** a write or query that skips its mapper, ownership or transaction checks.
   - **Bugs and edge cases:** null, an empty list, union types and each database, in every new check.
   - **Overengineering:** remove unnecessary special cases, abstraction, comments and tests. Reconsider the design when patches accumulate.
   - **Performance and load:** SQL counts and cost including joins, locks, savepoints and index use, rows and columns fetched, repeated work and memory retained across a batch or wait. Protect common paths with query-count tests. Apply the removal rule to regressions.
   - **Worker state:** statics, registrations made while handling a request, `flushState()`.
   - **Analyzer:** every removed form is reported and rules cover forwarded calls.
   - **New ideas** go in the ideas file.

   Say in the review request what the self-review found.
3. Ask both peers for review and resolve findings until both sign off.
4. Commit whole files with detailed bodies, splitting distinct changes. Back up private plans on `backup/declared-columns`. For implementation branches follow the [publishing workflow](2026-12-24-0640-modernization-orm-delivery.md#branches-and-review).
5. **Ideas round.**
   - **Independent discovery.** Ask each peer separately to audit the ORM and wider framework for improvements and bugs. Keep the ideas file private and withhold both peers’ findings until both have submitted their own. Run both audits even if the file is empty.
   - **Collective evaluation.** Independently verify findings against source and active plans. Share all three agents’ proposals with both peers. Challenge unnecessary complexity and costs, reconcile differences and loop until consensus. Handle verified bugs through the normal fix and review workflow.
6. Show the owner the agreed ideas in chat as short, simple bullet points, notify them, and wait for their decision.
7. Add approved ideas to the relevant active plans, get both signoffs and commit. In PR feedback rounds combine plan changes and fixes in the same review.
8. Clear the reviewed entries from the ideas file. Keep any ideas collected for the next round.
9. Start the next slice.

Use one combined ideas round for a slice that ends with a PR feedback round. Preserve independent discovery. Clear only findings already resolved or recorded in the plans.
