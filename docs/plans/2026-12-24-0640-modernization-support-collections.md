# Support helpers and Collections

Keep `Collection`, `LazyCollection`, chaining and streaming. Make item access, branching and side effects visible to readers and PHPStan. A misspelled field must be distinguishable from a legitimate null. Preserve efficient SQL projections and filtering.

## Delivery

- Work independently alongside [Orm delivery](2026-12-24-0640-modernization-orm-delivery.md). Use your own worktree and start each PR branch from merged `origin/next`. Keep private plans on `declared-columns`, backed up on `backup`. Use unpublished code only as reference.
- Work through the tasks below in order. Group related changes into coherent PRs when that avoids duplicate work. Publish and merge as each unit is ready. Overlapping files are fine. When the base moves, reconcile changes normally and check for new callers of removed APIs, even after a clean merge.
- Follow the [removal rules](2026-12-24-0640-modernization-eloquent.md#how-a-removal-is-done), [slice workflow](2026-12-24-0640-modernization-eloquent.md#workflow-for-each-slice) and `_tmp/agents/pr-publishing-next.md`. Use the Support session's own assigned Claude and Gemini peers in place of names in those guides. Both review plans, implementation slices and PR corrections before commit. Combine plan and code review for bot rounds. Keep separate ideas files.
- Check consumers in framework packages, skeletons and private apps and packages. Verify private changes against the candidate and commit them directly on monorepo `main` with the merge. Commit whole files only, with detailed bodies. Preserve other work in shared checkouts.

## 1. Replace indirect reads and throws

- Remove the global `optional()`, `Hypervel\Support\Optional` and `object_get()`. Forwarding reads through a wrapper hides the target type. Use `?->` for nullable objects, explicit array access for known keys and normal control flow for conditional callbacks. Check missing keys, lazy defaults and side effects. Leave Data's optional values and Inertia's optional props alone.
- Replace `throw_if()` and `throw_unless()` with native conditions and explicit throws so PHPStan checks branches and exception arguments directly. Preserve the exception, arguments and any consumed condition result. Evaluate the condition once.
- Remove `OptionalExtension`, the wrapper's `universalObjectCratesClasses` entry, macro fixtures and subscriber cleanup. Drop the `throw_if` special case in `SchemaAggregator` and the two throw registrations of `AbortIfFunctionTypeSpecifyingExtension`. Delete that extension when its last user goes. The routing work removes the abort helpers.

## 2. Remove higher-order proxies

- Dynamic dispatch hides the method and receiver behind analyzer extensions. Replace collection property chains with explicit callbacks such as `$users->map(fn (User $user) => $user->name)`. Check array items, class strings, method return values and early termination. Remove the proxy class, property dispatch, worker-wide proxy registration and related cleanup.
- Remove proxy forms of `tap()`, `when()` and `unless()` from the global tap helper, `Tappable` and `Conditionable`. Keep explicit callback forms. Preserve the original receiver for tap, single condition evaluation, the selected branch and its return value. Check default-only callbacks, null returns and nesting. Convert direct actions to plain statements where clearer.
- Remove proxy-only inference and generated signatures. Keep inference for real callbacks. Check the receiver before editing. Container bindings, scheduling and the global `when()` helper have different semantics.

## 3. Remove duplicate spellings

Use `contains()` and `avg()` instead of collection `some()` and `average()`. Check the collection interface and implementations. Replace `toPrettyJson($options)` with `toJson(JSON_PRETTY_PRINT | $options)` across its actual implementations, contracts and consumers, including paginators, resources, models, Fluent and MessageBag. Preserve caller flags and error behavior.

## 4. Make in-memory selectors explicit

- A mistyped path can yield null for every item. Two-argument field comparisons in `where()` use loose equality. Inventory callers of `valueRetriever()`, `operatorForWhere()`, `useAsCallable()`, `data_get()` and direct selectors across `Enumerable`, eager and lazy collections and subclasses. Include `value()`, `select()`, `firstWhere()`, keyed aggregates, grouping, sorting and multi-key forms.
- Cover item selectors in `Arr::pluck()`, `keyBy()`, `select()`, `sort()` and `sortDesc()`. A key into the array itself is a different operation. Leave other methods to the [array and path helper work](2026-12-24-0640-modernization-outside-database.md#the-removals).
- Replace string paths, key/operator/value overloads, in-memory `pluck()` and field-based `where*` methods with typed selectors, predicates or direct iteration. Require `Closure` for selectors so strings like `'count'` cannot silently call a PHP function. Keep type checks such as `whereInstanceOf()`. Assess value-only and no-key forms by purpose, including `contains($value)`, `whereNull()`, `unique()` and `sum()`.
- Preserve each caller's intended comparison, null handling, keys, ordering and duplicate behavior. Unkeyed `pluck()` appends while `map()` preserves keys. Avoid extra passes, temporary arrays and eager loading of lazy inputs. Check first-match termination, repeated iterator keys, keyed projections and model identity.
- Keep database operations on the server. Check the receiver even inside the query builder. Its SQL `pluck()` stays while its collection of unions needs explicit access to the query field. Never fetch rows to replace SQL projections or predicates in PHP.
- In `NoUnnecessaryCollectionCallRule`, remove checks and helpers specific to in-memory `pluck()`. Keep checks for counting or testing emptiness after SQL `pluck()`.

## Verification

Update types, stubs, generated declarations and PHPStan fixtures with each API. Use the same `src/phpstan/src/Rules/RemovedMethodRule.php` as general testing. Keep one table for functions and one keyed by method name with distinct hints per receiver where needed. Merge entries and preserve unrelated same-name calls. Verify diagnostics in application and test analysis. If Support lands first, register the rule in `src/phpstan/tests.neon` and allow its identifier through the test error filter. Preserve coverage of supported behavior and follow the test review rules for discarded machinery.

Confirm the machine is idle with the owner before benchmarking. The standing Orm confirmation covers only that work. Compare hot changes against the merged base using equivalent inputs and outputs. Measure eager and streaming paths, early exits, CPU and peak memory. Check SQL counts and selected columns for database-backed callers. Include relevant numbers in PRs. Follow the [public documentation guide](../agents/public-documentation.md) for fresh Collections guidance and update affected examples and links as the APIs change.
