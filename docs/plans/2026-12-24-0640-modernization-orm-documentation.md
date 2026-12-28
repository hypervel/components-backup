# Orm and Database documentation

Use the [public documentation guide](../agents/public-documentation.md) for every affected page. The tables assign tasks to files in `src/docs/`. Choose headings, examples and exact API coverage as each feature lands. Keep basic tasks possible from one page and link to the deeper decisions.

## Orm

Write fresh pages around the [Orm design](2026-12-24-0640-modernization-orm-design.md). An agent using an injected table needs a short path to its first query. An agent mapping a schema needs the full rules for declaring rows.

| Page | Task |
| --- | --- |
| `orm.md` | Choose mapped access. Generate and declare a minimal `Row` and `Table`, inject the table and read an immutable snapshot. Explain lifetimes and the key and context needed for queued work. |
| `orm-rows.md` | Map an existing schema. Cover keys, typed properties and hooks, storage, defaults, generated values, conversions, typed JSON documents and schema verification. Build on the entry example without repeating setup. |
| `orm-queries.md` | Filter, project, aggregate, paginate and stream typed results. Select output explicitly. Cover public cached lookups and invalidation together where supported. |
| `orm-relationships.md` | Declare, constrain, load, aggregate and write links, including pivots and polymorphic targets. Show query costs and unloaded-link behavior. |
| `orm-writes.md` | Insert, update and delete rows. Cover conditional and bulk changes, concurrency, results, effects and pruning where supported. Keep soft deletion together here, from declaration and default visibility through restoration and permanent deletion. Link here from rows and queries. |
| `orm-ownership.md` | Declare partitions, resolve the owner at execution, enforce source restrictions and handle jobs and authorized cross-owner operations. |
| `orm-testing.md` | Choose factories or in-memory fixtures and assert against the mapped target. Link to database isolation. |

## Database

| Page | Task |
| --- | --- |
| `database.md` | Choose SQL or Orm, check supported engines, configure the database and establish a first connection. |
| `database-connections.md` | Choose connections, roles and replicas. Manage session state, leasing and pinning, extensions and CLI access. Link to `pools.md` for shared pool mechanics. |
| `database-queries.md` | Execute raw SQL with bindings. Build reads with expressions, predicates, joins, subqueries, grouping and ordering. Choose how to fetch results. |
| `database-writes.md` | Write with the query builder. Cover batches, explicit whole-table writes, affected counts and `RETURNING` support by driver. Show a complete filtered write here and link to advanced predicates. |
| `database-transactions.md` | Set transaction boundaries, lock rows, handle retries and commit callbacks, and detect long transactions. |
| `database-migrations.md` | Generate, check, run and reverse migrations. Manage schema dumps and migration history. |
| `database-schema.md` | Define and change tables, columns, indexes and constraints. Explain driver limits alongside each operation. |
| `database-seeding.md` | Write and run seeders inside and outside tests. |
| `database-testing.md` | Isolate, reset and seed test databases, including parallel runs. Make SQL assertions and scope query capture and counts to the action under test. |
| `database-diagnostics.md` | Investigate a slow query or busy database with query events, cumulative time, `explain()`, plans and inspection and monitoring commands. Link to test capture and transaction monitoring. Keep optimization advice beside the affected operation. |

## Publish with the implementation

- Ship the public guide with general testing. Write `testing.md` (setup, cleanup, runners and time) and `console-tests.md` (immediate results and scripted input) from scratch. Update every console test example, including `prompts.md` and `testbench.md`. Check `artisan.md` for test callers and leave unrelated `DevCommands::artisan()` examples intact. Correct affected time and JSON guidance where needed. Keep private plans off public branches.
- Replace each domain with freshly authored pages under the [guide](../agents/public-documentation.md#write-every-page-from-scratch). Keep the existing pages usable until their replacements land. Fixing an example or link on a page awaiting replacement does not count as its rewrite.
- In the coroutine PR, correct spawning, context copying and locking in `coroutines.md`, `coroutine-context.md` and `static-analysis.md`. In the ClickHouse PR, correct endpoint selection and writer affinity in `clickhouse.md`. Keep both changes to the affected sections until each domain’s rewrite.
- Write the database testing, migration, schema and seeding pages with the database testing and migration PR. Retire `migrations.md` and `seeding.md` then. With the SQL changes, write the other Database pages and retire `queries.md`. Keep `src/docs/` flat on each branch so the website can import each version separately.
- Publish the Orm pages with the complete core and link from Database then. Keep the Eloquent guides available until the consumer switch. At the switch, retire all seven `eloquent*.md` pages after checking every supported task has a home. Write `api-resources.md` under HTTP & Routing for API and JSON:API resources, including explicit field selection. Update `porting-from-laravel.md`.
- Keep queued handoff and reloading by key in `queues.md`, linked from events. Keep shared pagination, collections, schema parser, Redis, ClickHouse, nested set and tenancy guidance on their own pages. Update affected package examples with their callers.
- Document the Orm rules in `static-analysis.md` with the core and remove the Eloquent rules there at the switch.
- In each PR, update the sidebar, incoming links and anchors together. Check references from `AGENTS.md` and `docs/agents/`, including the diagnostic guidance they rely on. Check that links land on the intended task and examples work against the code shipped in that PR.
