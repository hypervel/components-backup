# Delivering the Orm

Build the [stateless mapper](2026-12-24-0640-modernization-orm-design.md) directly on `next`. Use the [database work list](2026-12-24-0640-modernization-eloquent.md) for shared rules, detailed fixes and work after the switch. Follow the [documentation map](2026-12-24-0640-modernization-orm-documentation.md) in each PR.

## Branches and review

- Start each PR from the latest merged `origin/next`. Keep code on `declared-columns` frozen. Use `git diff origin/next...declared-columns` to inspect the reference from the common base, then compare the relevant files with current `next` before adapting them. Check history when intent is unclear. Never merge these branches into each other. Keep private plans on the reference branch backed up on `backup`. Ship the public writing guide in the first affected PR.
- Finish, review, publish and merge each coherent change before building the next on it. The six PRs below follow real dependencies. Adjust boundaries with the peers when a split would require temporary APIs, repeat work or prevent useful review. No file-count target. Review large changes in working sections within one PR.
- Use the [slice workflow](2026-12-24-0640-modernization-eloquent.md#workflow-for-each-slice) and the monorepo’s `_tmp/agents/pr-publishing-next.md`. Both `claude-modernization` and `gemini-modernization` review revised plans, implementation slices and PR fixes before commit, including at checkpoints where the publishing guide names one reviewer. Combine each approved bot round's plan and code in one review. Check which bots actually reviewed the diff. A skipped review leaves both peer checks in force.
- Check affected private consumers in each PR. Prepare changes directly on monorepo `main`, verify against the candidate and coordinate the local components checkout and whole-file commits with the merge. Keep the active framework install usable. Recheck the integration against merged code when it differs.

## PR sequence

| PR | Independent result | Work from the reference and new requirements |
| --- | --- | --- |
| 1 | Database testing and migration integrity | Deliver [isolation, assertions and query diagnostics](2026-12-24-0640-modernization-eloquent.md#database-testing) and [migration checks](2026-12-24-0640-modernization-eloquent.md#migration-integrity). Carry over command failure output. Preserve the runner's existing missing-client diagnostics. Change test cleanup with the code that owns the state. Leave mapped row assertions for the core. |
| 2 | Explicit route and channel inputs | Carry over typed parameters, enum binding, Wayfinder, explicit lookups and 404s, request, policy and controller changes. Remove model binding including `UrlRoutable` where required. Remove `abort_if()`, `abort_unless()` and `Application::abort()`. Keep `abort()` for status codes and migrate response and `Responsable` callers. Cover tenant URLs and float round trips in PHP and TypeScript. A missing Telescope entry returns null. Include the data helper fixes and remove dynamic shorthand in views, redirects and mail. |
| 3 | SQL and transaction primitives | Deliver the [base query fixes](2026-12-24-0640-modernization-eloquent.md#query-and-model-fixes) and [safe batches](2026-12-24-0640-modernization-eloquent.md#write-and-hydration-changes). Include strict predicates, removal of dynamic wheres and `findOr()`, iterable list inputs, typed counter amounts, PostgreSQL `whereInteger()` bindings and the [raw integer-list optimization](2026-12-24-0640-modernization-orm-design.md#shared-improvements), binding masking, positive transaction attempts, strict binary codecs and shared trait reflection. Check current cast callers before removing codec registration. Move dependent removals to the switch. Add update and delete returning operations where supported, testing each dialect. |
| 4 | Passport and OpenID Connect | Consolidate OIDC in Passport using the session models on `next`. Bring typed access-token claims, MCP callers, migrations, provider discovery, CI and conformance coverage together. Leave the broader [protocol redesign](2026-12-24-0640-modernization-outside-database.md#later-plans) separate. |
| 5 | Complete injectable Orm | Implement the design, tooling, tests and public pages. Review reads and writes separately, then verify them together on real application tasks. Keep current consumers working during this PR. |
| 6 | Switch all consumers and remove Eloquent | Convert framework packages, skeletons, private consumers, tooling and docs together. Review by dependency group, separate removal commits where possible and obtain integrated signoff. Provider boot, queue restoration and SQL types share the old wiring, so delete it in the same PR as the last consumer. |

For each group, check source, migrations, configuration, stubs, tests, analyzer rules, type fixtures and app callers. Carry general PHPStan improvements with the first change needing them. Check the actual diff before repeating work already on `next`, including worker state, connection setup and version checks.

### SQL and Passport boundaries

- Keep the SQL builder independent of Orm. Lower mapped subqueries inside Orm. Apply the [explicit bulk-write rule](2026-12-24-0640-modernization-orm-design.md#writes-and-effects) to mapped queries in PR 5. Apply it to SQL in PR 3 if caller predicates can be distinguished without changing Eloquent's scope handling. Otherwise apply it in PR 6 when those scopes go. No bypass.
- Passport owns the OIDC columns, `Passport\Oidc` namespace and `passport.oidc` settings. Its discovered provider registers the OIDC provider. Keep schema, tenancy policy and the prune command available. Enable routes, listeners, scopes, token response and scheduled pruning only when configured. Check package boundaries, fresh installs, upgrades and disabled-package tests.

### Core checkpoints

- **Declarations and reads.** Inject stateless tables from the start. Use the existing SQL layer. Type Orm callbacks as `Closure` from the outset. No new facade, locator, Active Record bridge or second SQL compiler. Keep morph aliases separate from Eloquent's map. Include generators, projections, filters, ownership, relations and conversion. Keep command names unique. Check mapping and schema on each driver. Test actual calls from handlers, including grouped alternatives, contextual reads, nested projections and batched relations.
- **Writes and effects.** Include conditional and bulk writes, inserts with read-back, transactions, ownership, pivots, factories, assertions, invalidation and diagnostics. Exercise the authentication and tenant integration points with executable fixtures before switching packages. Check static and runtime failures together.
- **Coverage and cost.** Walk applicable Eloquent, upstream and reference tests by behavior here. Cover each supported case and account for intentional removals before deletion. Use the [measured workloads](2026-12-24-0640-modernization-orm-benchmarks.md) and [optimization targets](2026-12-24-0640-modernization-orm-design.md#optimizations-to-carry-over-from-04). Compare against optimized Active Record and `0.4` with equal results, SQL counts, CPU, memory, throughput and latency. Include unchanged assignments, JSON read frequency, suspended requests and jobs, and complex owner-scoped operations.

### Consumer switch

- Begin the private caller audit once core APIs are stable. Check Workflow and Webhooks for implicit 404s, mutable visibility, observer cancellation, quiet writes, factories, morph keys, owner scopes, relation loads and model payloads. Cover `CreateWorkflow`, `ArtifactStore`, history export and the null-result cleanup inside `WorkflowExecution::repair()`.
- Convert shared auth, tenancy, permissions, queued work, caches and output first. Move all package mappings and first-party morph aliases. Verify package migrations and tenant variants, concurrent owners, same IDs on different tables, readers and writers, and frozen partitions. Test the full caller paths and their query counts.
- Replace model payloads across jobs and events with keys and explicit lookup context. Replace cached models with checked plain snapshots. Select package table and row variants at boot. These [framework dependencies](2026-12-24-0640-modernization-outside-database.md#the-removals) land here even though the full queue, cache and configuration redesigns come separately.
- Remove old model boot and resolver bindings, model types in Query and Blueprint, commands, factories, helpers, stubs, imports, integrations, rules and test infrastructure. Reject `EventServiceProvider::$observers` at registration and point write observers to `#[WriteEffect]` on the table. Review the package upstream guidance and update affected guides. Search literal class names, config and generated files too. Verify the skeletons and private applications against the integrated result. Before PR 6 merges, show the owner the exact before and after for remaining Orm and framework assumptions in both the components and monorepo `AGENTS.md` files. Get explicit approval before editing either.

## Reference work to preserve

Use the [removal inventory](2026-12-24-0640-modernization-eloquent-done.md) to find callers and the failure that motivated each change. Where APIs differ, protect the behavior through the new contract.

| Area | Regression cases or disposition |
| --- | --- |
| Identity and hydration | Keep writes tied to the stored source and key. Reject wrong-row and mixed-source inputs. No partial rows, alias collisions or aggregate hydration. Match repeated binary owners by bytes on PostgreSQL, once per distinct owner in a joined batch. |
| Declarations | Preserve schema and conversion checks, precise defaults, missing-field errors, generator naming and typed overrides. Cover invalid JSON shapes, readable optional values and repair writes. All encrypted fields in a mapping use the same configured encrypter. Test a custom key and rotation across scalar and collection conversions. |
| Writes | Preserve linkable operations only, stable update-or-create inputs, restore only deleted rows, refresh generated values and avoid unnecessary owner reads. Test pivot lists with repeated keys and changed inputs. |
| Package behavior | Keep cleared remember tokens null, empty Sanctum abilities as `[]`, monotonic last-used updates, single reads of Passport and Passkey fields, Activity Log subject and causer, and AI steps per rendering. Preserve custom provider behavior and avoid repeated external calls on persistence failures. |
| Superseded mechanisms | Drop columns classes, fill and force variants, model hooks, magic forwarding, model-specific collections, custom builder discovery, dirty tracking and their emulation in analysis. Typed rows, explicit writes, table services and checked result types own those tasks. |

## Status

Next PR: database testing and migration integrity. Use the developer services in the monorepo’s `dev/compose.yml` as disposable fixtures. Keep the four-driver runner isolated from them.
