# Orm design

A stateless Data Mapper for Hypervel. Use `Hypervel\Database\Orm` for row mapping, `Hypervel\Database\Query` for SQL and the existing database layer for connections, transactions and dialects. Keep one implementation of each. The [comparison](2026-12-24-0640-modernization-orm-benchmarks.md) explains why field conversion, result shape and relationship loading matter more than the pattern's name.

This is the proposed contract for owner review. The [database plan](2026-12-24-0640-modernization-eloquent.md) retains the implementation order until the design and results have been reviewed.

## What an application writes

Inject a table. Describe a read on a fresh query. Use a row as an immutable snapshot, and name the fields to change at the write site. Reading a property never executes SQL.

```php
final class Order extends Row
{
    #[PrimaryKey]
    public int $id { get => $this->value(__PROPERTY__); }

    #[OwnedBy(TenantPartition::class)]
    public string $tenant_id { get => $this->value(__PROPERTY__); }

    public int $customer_id { get => $this->value(__PROPERTY__); }

    public string $status { get => $this->value(__PROPERTY__); }

    /** @var array{channel?: string} */
    public array $settings { get => $this->json(__PROPERTY__); }

    #[BelongsTo(CustomersTable::class, foreignKey: 'customer_id')]
    public ?Customer $customer { get => $this->related(__PROPERTY__); }
}

/** @extends Table<Order> */
final class OrdersTable extends Table
{
    protected const string NAME = 'orders';
    protected const string ROW = Order::class;
}
```

```php
final readonly class PendingOrders
{
    public function __construct(private OrdersTable $orders) {}

    /** @return list<Order> */
    public function forCustomer(int $customerId): array
    {
        return $this->orders->query()
            ->where('customer_id', $customerId)
            ->where('status', 'pending')
            ->with('customer')
            ->orderBy('id')
            ->limit(50)
            ->get();
    }
}
```

```php
$order = $this->orders->insert([
    'customer_id' => $customerId,
    'status' => 'pending',
    'settings' => ['channel' => 'web'],
]);

$changed = $this->orders->update($order, ['status' => 'paid'], when: ['status' => 'pending']);
if ($changed !== 1) {
    throw new OrderNoLongerPending($order->id);
}
```

The condition and change are one SQL operation. Another writer can win, and the original snapshot still says pending. Read again only if the operation needs fresh data. A real relationship between two owned tables also needs an owner-preserving foreign key or a checked link operation.

Use `Rows/Order.php`, `Tables/OrdersTable.php` and, where needed, `Queries/OrdersQuery.php` and `Projections/OrderSummary.php` within the owning module. The table is the data access service. Domain actions may coordinate several tables. Do not generate a repository, create-input class or query class for every table.

## Objects, state and cost

| Lifetime | What belongs there |
| --- | --- |
| Worker | Stateless injected tables, immutable maps for declared classes, relation definitions, codecs, listener registrations and how to resolve a target. Bound by application declarations. No result, tenant, physical connection, transaction, dynamic table name or mutable query in shared state. |
| Query | Caller-owned filters, relation requests, projection, order, grouping, limits and explicit target choices. Each `query()` starts fresh. Clone to branch. Execution and pagination must leave the caller's query reusable. |
| Operation | Resolve the current owner, physical table and connection at execution. Acquire a lease through the existing manager. Keep a transaction on its writer. Carry one immutable description of the resolved source (including the table class for batch loading) across a homogeneous result batch. No reference from a row to a handle, request, container or parent graph. |
| Row | Its values, source, immutable key if any, and explicitly loaded relations. Discard with the result. No identity map, original copy, dirty tracking, implicit flush, object graph persistence or global registry of rows. |

Compile stable declarations once. Check class and marker validity without a database query or resolving live context. Resolve relation targets by their declared table, without constructing mutually dependent tables recursively. Publish only complete maps. Use the same descriptions for execution, schema verification and generators. Analysis reads declarations from source without booting the application. Boot configuration picks a compatible package table and row pair once. A table that changes physical name or connection uses a trusted resolver at execution. A constructor never captures the first caller's selection.

### Rows and conversion

- One native property per column. The property name is the column name. Its type specifies the read type, accepted application value and nullability. Markers express storage or behavior the type cannot. Relation attributes identify loaded links. Use typed methods for calculations. No convention-based relationship or accessor discovery. A package variant that adds a typed owner column or changes the key type has its own row declaration. Share identical fields via a trait on final rows. Type shared operations against the common fields only. For example, Permission's integer and UUID variants declare their keys separately.
- Keep construction internal to hydration. A final protected constructor initializes private readonly storage. The mapper uses a scope-bound batch factory prepared once per class. Keep the source private and reject dynamic fields. Reject mutable public state, setter hooks and ambiguous declarations when preparing the map. Protect the stored array and relation values from mutation. Normalize driver streams to bytes once. Preserve null, false, zero and empty strings distinctly. A missing field is never an implicit null.
- Use get-only hooks over a packed list of stored values. Compile the explicit select list, field positions and conversions together. Use `fetchUsing(PDO::FETCH_NUM)` and `getForModels()` only when the fresh builder's `supportsAttributeRows()` allows it. Otherwise pack named or object results by column name, including ClickHouse and custom processors. Never depend on physical column order. Keep extra match keys separate. Pack cached data and insert inputs by field name in the same order. Share field positions across rows. Keep conversion rules on the worker map. A hook reads a direct scalar with `value(__PROPERTY__)`, calls its conversion directly for other kinds (`boolean`, `json`, `date`, `optionalJson` for nullable JSON), or reads a loaded link with `related(__PROPERTY__)`. Generate one correct expression for each declaration. Check it in source analysis and derive the return type from the declaration. This avoids a conversion switch on every scalar read. Boot reflection can check signatures only. Preserve null before converting nullable booleans or enums. No per-read reflection or runtime code generation.
- Convert JSON, dates, binary identifiers and expensive custom values on access. A present optional JSON key read through `??` converts once. For several reads use one local and pass it to helpers. Do the same for dates, including Sanctum's expiry check, so a presence test and a comparison cannot parse the same timestamp twice. Release large values before long waits. No worker, request or row cache of decoded documents. Throw for invalid JSON or shape on access. Preserve SQL null and the declared nullable JSON-null rule. Replacing bad data must not require decoding it first.
- Use UTC `CarbonImmutable` dates. Parse the complete stored format with `DateTimeImmutable::createFromFormat()` using `!` and an explicit UTC zone. Reject parse errors and warnings, then wrap once with `CarbonImmutable::instance()`. Preserve storage precision. Keep date-only fields distinct. Normalize driver values where the PHP types differ, including integer booleans on MySQL and SQLite. Preserve scale for decimal strings and refuse excess precision. Require backed enum cases on writes. Treat UUIDs and ULIDs as strings, including when the driver stores 16 bytes. Use the same conversion for filter bindings, joins, relationship keys, writes, returned fields and projections. Compare keys in their declared representation.
- Carry over the [declared column rules](2026-12-24-0640-modernization-eloquent.md#settled-design-declared-columns) for supported storage kinds and marker combinations. A custom cast explicitly converts between storage and a checked value. Mutable containers returned by a conversion cannot alter stored data or later reads. A changed value must be written explicitly. Use a typed table operation for a logical change involving several columns.
- Use `#[DefaultValue(...)]` for a known application literal, since a virtual or readonly property cannot hold a declaration default. `#[DatabaseDefault]` delegates an omitted value to the server. `#[DatabaseGenerated]` is read-only. Reject conflicting sources. Use explicit created, updated and deleted timestamp markers. Compute a write's clock value once. Only stamp columns that apply to that operation.
- Designate one non-null `int` or `string` primary key, or leave the row keyless. An integer key increments unless explicitly disabled. Identity lookups take a scalar or a list for list operations. Require canonical integer strings at text boundaries. Reject lossy coercion, including leading zeroes, decimal and exponent forms. Keyless rows can be queried and inserted. They cannot act as a single-row write, refresh or cursor identity. Named alternate relationship keys retain their own storage rules.

## Queries and results

`OrmQuery<TRow>` composes the existing builder. Expose typed methods and build a fresh SQL query for each execution. Do not subclass the SQL builder or forward arbitrary calls. A query must not compile a nested query or bind an owner early. Preserve grouping and binding order when building SQL. Apply each filter once. A query that crosses coroutine contexts executes under the current one. Reject a captured row operand if its source no longer matches.

- `get()` returns a list of complete rows. `first()` and `find($key)` return a row or null. Keep required-result and exactly-one checks distinct. Handle HTTP status at the caller. `findMany()` reads in batches within driver parameter limits. Use one typed collection library for further transformations. No special collection that turns a subset back into a writable query using its first member.
- Use typed table methods for named queries and real methods on a typed query subclass for chainable filters. Keep successive predicates grouped, including alternatives inside reusable filters. Use explicit methods for nulls, flat membership lists, ranges with two bounds, column comparisons, subqueries and nested conditions. Validate operators and bindings against column kinds. Reject value comparisons on encrypted or hashed fields except null tests. Preserve index use. A query filter never supplies insert values.
- Exclude soft-deleted rows by default on each mapped source, including related queries, eager loads, existence checks and counts. `withTrashed()` includes them and `onlyTrashed()` selects them exclusively on that source. Neither choice propagates to another table or alters its ownership rule. `forceDelete()` changes the write, never its selection.
- Prefer `exists()`, `count()`, `value()`, `pluck()` or a declared projection for narrow reads. Return converted scalar results directly. Avoid constructing rows for aggregation. Use `getAs()` and `firstAs()` with a typed readonly result class. Constructor names choose the source columns. Map computed expressions and relationship aggregates by explicit alias to typed result fields. Reject missing, duplicate or incompatible fields and aliases hiding a real column. A projection has no write identity, relation state or silent fallback to the full row.

```php
final readonly class OrderSummary
{
    public function __construct(public int $id, public string $status) {}
}

$orders = $this->orders->query()
    ->where('customer_id', $customerId)
    ->getAs(OrderSummary::class);
```

- Use named table joins for mapped sources. A full-row join selects the root columns only. Projections name ambiguous sources. Retain aliases, grouping, correlated conditions, ordering, locks, aggregates, CTEs and subqueries through the same dialects. SQL outside mapped operations belongs to an explicit lower-level query. Never return a trusted writable row from arbitrary SQL.
- Support offset and cursor pagination, chunks, lazy batches and single-pass cursors. Use a stable unique ordering for keyset iteration. Capture the next key before invoking user code. Load requested relations per page. Streaming a single cursor cannot implicitly run relation queries on its occupied connection. Use bounded pages when a graph is needed. Close on early exit, exception or cancellation. Resolve the source when iteration starts and reject a switch mid-stream.

## Automatic ownership

Ownership is a row constraint, independent of database partitioning, global filters and events. A table can be global or declare a partition provider for an immutable owner column. The ORM knows the column, its conversion and the provider. Tenancy, Permission, AI and private packages supply context and policy. Their callers omit owner predicates and insert values.

- Bind the owner from the executing coroutine at each terminal operation, including subqueries, existence checks, joins, aggregates, writes, relation discovery and pagination. A missing required owner fails before SQL. The absence of a configured integration is a boot decision. A missing runtime value cannot turn an owned table into a global table. Check policy once known, including direct use of a stock table where the deployment requires an owned variant.
- Group caller predicates and add mandatory predicates outside them. Scope the nullable side of outer joins in the join condition. Apply the constraints of every mapped target, including intermediate tables, self-join aliases and pivots. An OR, removal of ordinary filters, force delete or disabled listener can never remove them. Stamp inserts, reject attempts to supply or change reserved columns and enforce write permissions including frozen partitions.
- A write or refresh on a loaded row first checks the mapped type, original physical table, connection and role, actual owner and stored key. Reject mismatches before SQL even if two databases have matching IDs. Base and explicit writer refer to the same logical target. An explicit reader cannot silently become a writer. Include the owner and key type in in-memory matching. Validate an entire batch before acting on one member's source.
- Central credential lookup, administrative reads and tenant maintenance are explicit package operations with their own authorization. Record the actual owner of each returned row on cross-owner reads. A read across owners grants no write capability. For a write enter the intended context and obtain the row through the scoped table. Tenant roots, tenant credentials and global tables have distinct policies. An ordinary foreign key named `tenant_id` does not establish ownership.
- Validate table policy in schema verification as well as at use. Keep raw SQL and raw table builders explicitly outside ORM enforcement. Preserve any independent connection-level rules. A change of context cannot reuse an old prepared binding, loaded relation or cached result as proof of access.

## Relationships

Declare the target table and foreign keys on typed properties. A missing local or referenced key means the declared primary key only where unambiguous. Check column types, storage and connection compatibility at map construction wherever fixed. Express to-one, to-many, through, many-to-many and polymorphic links with explicit metadata. A typed pivot result pairs the target with its link data. Never mutate the target to attach a pivot.

- `with('roles.permissions')` batches keys once per level and compatible target. Order and deduplicate keys without losing parent order, duplicate parents, null links or link fields. Respect per-parent limits. Use the known offsets of pivot and through fields, discard the extra `hypervel_row` rank and pack only declared fields. The last returned value may be the rank. Share same-table reads only for identical ownership, filters, ordering, selections and link semantics. Use a joined read when requested and safe for the cardinality. No per-parent lookup loop in application code.
- A declared but unloaded relationship throws even under `??`, `isset()` and `empty()`. Loaded null and an empty list are valid. A presence check reports whether the query loaded the relation. For already fetched batches, `$table->load($rows, 'roles')` uses the same matcher, checks mapping, connection, table and owner, preserves existing links and returns new snapshots only where needed. Load on the compatible role and retain the original source, including an explicit reader's write restriction. Only the mapper attaches links. Data conversion and Scout can request that batch explicitly before formatting or indexing. No I/O in a hook or serializer.
- Use an explicit related query for further filtering. Keep relationship constraints outside caller OR groups. `whereHas()`, counts and other aggregates use mapped keys without loading rows. A relation insert supplies its link values and rejects conflicting input. A write with no valid link operation fails before SQL.
- Morph aliases are stable, explicit and unique. Closed sets use the declared types. For an open wildcard, discover distinct aliases at execution on the current owner's source only. Reject unknown aliases, keep null semantics and apply target filters only to relevant types. Do not recursively invoke discovery through the same filter. Batch by alias and compatible source.
- For attach, detach and sync, the relation owns the link keys, owner and morph type. Accept flat IDs or records naming the related key and typed fields. Ignore input iterator keys. Check all supplied rows and target types. Reject conflicting duplicates and shared versus per-link field conflicts before writing. Owned references need a structural guarantee such as an owner-qualified foreign key, or a scoped batched target check protected against changes until write. A scalar ID alone cannot establish its source. Deduplicate IDs and request locks in stable key order for both pivot checks and batched writes.
- Preserve transactional sync, result ordering and exactly one touch when needed. Batch compatible links within driver limits. Reject mixed-owner and incompatible connection inputs before modifying links. Do not load one object per key merely to bind a list.

## Writes and effects

Only the table and its mapped queries execute writes. The same column and ownership rules cover related operations, increments, soft deletion, pruning, upserts and bulk writes. No unrestricted path on a relation. The ORM accepts explicit named fields owned by application code. A request DTO or action selects allowed fields. Never pass a whole request or a generic data object's exported fields to a write. Type checking alone does not authorize changing a privileged column.

| Operation | Contract |
| --- | --- |
| `insert($values)` | Create and return a complete stored row. Validate required fields, apply defaults, generated IDs and timestamps, and encode once. Use known values and the inserted key where sufficient. Read back only unknown server values using returning support or one writer lookup by a proven key. Verify that fallback is possible before inserting. |
| `insertMany($records)` | Write without materializing rows. Validate shapes, ordering and required values across the batch. Align bindings by name, reject inconsistent column sets and respect statement limits. Provide a non-returning path for keyless inserts with server-generated data. |
| `update($row, $changes, when: [...])` | Check the source and add the key and any expected values as predicates to one partial update. Return the driver's affected count. Only the named changes and applicable system fields are written. No implicit refresh. |
| `updateReturning($row, $changes, when: [...])` | Same predicates as `update()`. Return the affected row, or null for an affected count of zero. Null alone does not prove absence. On PostgreSQL and SQLite use a single update returning the declared columns in map order. On MySQL and MariaDB read by scoped identity under a lock in the same writer transaction only after a positive count. Never follow a miss with a lookup. A concurrent insert could make an unrelated row appear to have been updated. |
| `delete($row)`, `restore($row)`, `forceDelete($row)` | Check the source. Mark a soft deletion when declared, restore only deleted rows and hard-delete only selected rows. Preserve ownership and other predicates. Return affected counts. |
| `refresh($row)` | Check the source and read a new snapshot from the writer using the stored identity. Return null if absent. |
| Query updates and deletes | Target the rows selected in the current context and return affected counts. Respect ordered limits, offset and distinct root identities on joined writes. Reject extraneous arguments, especially an ID passed to query delete. |
| `upsert()` | Require a meaningful conflict key and update list. Never update protected columns. For owned tables include the owner in the conflict target and reject dialects where another unique key can trigger an update, including MySQL and MariaDB. |

A checked transition changes a tested value, such as an expected status or a revision increment. Test for one winner. Plain updates cannot distinguish an unchanged row from a missing row on every driver. Avoid a blanket exception, connection-wide found-row mode or an extra existence query. A partial update alone cannot prevent two writers changing the same field. For create-on-conflict operations, handle only the relevant unique violation, preserve the caller's predicates, use the writer for recovery and keep the transaction usable.

Each named assignment requests a write, including the applicable timestamp. `updated_at` records the write and can advance even when the assigned value is unchanged. Dispatch write effects only for affected rows. An affected row alone does not prove a value changed. Never silently discard an assignment based on an old snapshot or inferred SQL equality. That can lose a concurrent edit or suppress a case-only change under a case-insensitive collation.

For a transition that must run only once, include the previous state in the same statement, for example `update($token, ['revoked' => true], when: ['revoked' => false])`. A failed condition advances no timestamp and runs no write effect. For an edit form send only edited fields, distinguish omission from null and skip an empty patch. For a full submission, check the revision the editor saw and include it in the update condition. Comparing the submission with a newly fetched row cannot tell an intended change from a stale field. An import or replacement that must suppress identical writes across several fields needs a domain comparison against current values under a writer lock. Batch those reads in key order. `when:` alone cannot express arbitrary equality of structured data.

A read followed by an explicit unchanged assignment takes two statements where a clean model save took one. A read, change and fresh response costs two data statements with returning and three without, plus transaction control where needed. Use the count form when only confirmation matters. For a response that needs current state even after a failed condition, use a separate scoped writer read under the intended isolation level. Do not treat that read as proof of a successful transition.

- **Domain rules.** Put multi-step work in typed table methods or actions on the actual writer. A shared write path owns mandatory checks so a direct or bulk operation cannot bypass a required fence. Workflow deletion and restoration disable intake in the same transaction without restamping lifecycle time. Webhooks generate missing signing secrets on create and cancel parked deliveries on deletion. Nested set changes lock and move the affected tree as one operation.
- **Write effects.** Declare each effect with `#[WriteEffect(EffectClass::class)]` on the table. Compile the ordered list of worker-safe handlers once. Skip allocation and dispatch when there are none. Deliver operation kind, source, affected identity and named changes where known. Distinguish attempted fields from actual differences. Do not reconstruct an authoritative after-row from a stale snapshot. For an exact prior value use an atomic condition or read under a lock within that operation. A stale webhook endpoint could otherwise leave the intermediate owner's routing cache intact. Activity diffs need the same care. Use a returned row or explicit writer read for server-computed results.
- **Transactions.** Required database work runs inside the write transaction. Defer external work on the same connection through `afterCommitOrNow()`. Capture stable IDs, previous and new routing keys and partition values at write time. Re-establish the intended context when necessary. Drop callbacks on rollback and failed retries. An error after commit cannot undo the SQL. Do not retry it as a failed transaction. Propagate cancellation and release only owned resources.
- **Bulk operations.** Non-cached tables without per-row effects keep a single statement when the dialect permits. Direct and related queries use the same table path. When exact keys are required, use returning or select keys on the writer and constrain each write to its batch in one transaction. Group ORs, preserve ordered slices when sort fields change, deduplicate joined matches and avoid recursively dispatching the batch. Batching bounds statement size, not the lifetime of locks in an atomic operation. Where keys alone cannot enforce the invariant, reject bulk writes and name the required operation, such as a tree move or workflow intake change. Do not provide a generic skip flag.
- **Caching.** Clear request memos immediately. Invalidate shared keys after commit, preserving existing fill coordination, remaining attempts on ordinary failure and immediate cancellation. Bypass shared reads inside an applicable transaction. Validate source and row variant before rehydrating cached data. Retain cached misses where intended. Scout uses confirmed changes to schedule indexing or removal and handles soft deletion. When current searchable data is needed, synchronous indexing can require a writer read. Batch by key and avoid repeating a read that queued indexing already performs.

## Integration and checks

- Select output through a typed projection, resource or Data response. Final `__serialize(): never` and `JsonSerializable::jsonSerialize(): never` throw even for nested rows. Default resources reject rows with guidance to map the fields. Never traverse all hooks, print credentials or fetch missing relations by accident. Preserve sensitivity metadata for tooling that formats diagnostics or generates public projections. Jobs carry keys and lookup context and load under their own owner. Follow the [queue and cache contracts](2026-12-24-0640-modernization-outside-database.md) for typed plain data.
- A route returns an explicit response and status. Resource and JSON:API adapters name fields. `__debugInfo()`, logging, exception reporting, Telescope and Sentry format a nested row as its class and safe key only, using the canonical text form of binary identifiers and omitting sensitive keys. They must not invoke its JSON encoder or access unloaded fields.
- Compile diagnostic subscriptions alongside table effects. Telescope can subscribe across tables to confirmed write summaries (operation, table, safe key or count and field names) and one hydration count per batch. Build no payload when unobserved. MCP checks declared client creation effects and defaults before using stateless registration. Diagnostics and built-in memo invalidation alone do not require storing a client.
- Inject tables into authentication, permission, search, notifications, policies and actions. A row may answer a pure question from loaded values. Operations requiring SQL or services receive the row explicitly. Keep Passport and Sanctum writer reads and cache rules, tenant-bound credentials, permission teams, AI partitions and typed application user variants. Pick compatible variants from configuration during boot. Use distinct mappings where the key type differs. Keep driver-specific formats and supported read and write capabilities explicit for ClickHouse.
- Generators produce named table and row classes with explicit mappings. Schema verification checks physical names, type, storage, nullability, defaults, generated columns, ownership, identity, relation keys and indexes relied on for write safety. A factory definition builds typed input for the same insert path. An in-memory fixture supplies all fields and carries no authority to mutate stored rows. Database assertions resolve the same mapped target and encode values consistently.
- Native PHP and PHPStan check direct field types, projection fields and row arguments. Keep concrete conversion helpers natively typed. Use the backed enum class to infer the enum type. Only narrow a hook's return type after checking its helper, marker, `__PROPERTY__` and nullability. Limit `value()` to direct scalars, `json()` and `optionalJson()` to the corresponding array shapes, and `related()` to declared links. ORM rules inspect literal and known array shapes for insert, update, factories and batches, filter operands, relation paths, markers, incompatible keys, invalid aggregates and unsupported operations. Dynamic input still goes through runtime checks. Diagnose only definite mistakes. Adopt a repeated-JSON-read warning only if it catches costly same-path reads in real callers without flagging mutually exclusive branches or reassigned variables. Do not promise static proof of query counts or data-dependent load state.
- The [shared validation](2026-12-24-0640-modernization-orm-benchmarks.md#shared-validation) distinguishes measured cases from requirements that still need production verification. Check package workflows and statement counts as part of each conversion. Include the unchanged-write cost when assessing the production design.
