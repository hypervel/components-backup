# Orm benchmarks

## What the comparison establishes

Three independent prototypes compared stateless table services and immutable results with the optimized declared-column Active Record baseline. Each used the pooled Hypervel database layer against local PostgreSQL 17.12 and MySQL 9.7.4, PHP 8.5.14, Swoole and CLI OPcache. Each checked results and statement counts before timing. Compare within a row. The fixtures, ownership checks, conversion costs and amount of generic code differ between experiments.

- In the shared HTTP test, Orm served 4–5% more requests per second with 5–6% less CPU per request. Memory during 40 suspended jobs was close, 3.36 MiB versus 3.38–3.39 MiB. For 1,000 held tokens it used 1.90 MB versus 2.60–2.61 MB.
- The biggest CPU savings were roles with grants (65–67%) and activities with subjects and causers (about 51%, with one fewer query).
- Explicitly assigning the same value still sends an update, which can advance timestamps and run effects. On PostgreSQL that took 674 µs against 175 µs for a clean save and 272 µs for a conditional transition that did not match. A fresh MySQL response took 1,759 µs against 1,553 µs for returning a possibly stale model from memory. MariaDB also needs the extra read. Only MySQL was timed for that path.
- Returning only the fields a caller needs helps either design. On PostgreSQL a 50-token check took 405 µs with models, 374 µs with the scoped Active Record query and typed results, and 355 µs through the specialized table.
- Loading related rows together and mapping them to small typed objects saved CPU, especially for many-to-many reads. The activity feed with two relations was close to even in one experiment.
- Converting every field on fetch loses badly when an application reads only a few. Keeping decoded JSON alive across I/O costs memory in proportion to the number of live documents. A typed property can convert on access without storing the result.
- The independent prototypes did not implement the full write lifecycle. Active Record dispatched events even without listeners. The shared validation also tested active listeners and commit costs. These measurements cannot establish a production speedup. Some date and binary ID optimizations also apply to Active Record.

These are measurements of disposable prototypes. The workload descriptions preserve comparison points. The tables cover one shared validation followed by the three independent baselines. The original scripts and raw samples were temporary. Do not treat rounded medians as regression thresholds or extrapolate localhost results to a production deployment.

## Shared validation

The shared prototype exercised the [proposed design](2026-12-24-0640-modernization-orm-design.md) against the same local engines. It combined a table service, a query wrapper, packed rows with get hooks, typed projections, execution-time ownership, batched relationships and writes with optional effects. This tests those decisions together. It does not measure a finished ORM.

### Database and application work

Median elapsed / process CPU in µs per operation. PHP 8.5.14 with CLI OPcache and JIT off, Swoole 6.3.3, PostgreSQL 17.12 and MySQL 9.7.4. Seven samples per case, rotating variants, 20–80 operations per sample after six warmups. Both sides used the pooled framework connection, the same database contents and matching application outputs. SQL counts exclude transaction control. CPU includes user and system time in the PHP process, excluding the database.

The main Active Record (AR) baseline used declared fields and a lean execution-time owner filter. A separate run within the same comparison used the actual Tenancy trait on token reads. A token lookup with that trait took 187 / 97 on PostgreSQL and 152 / 91 on MySQL. Fetching 50 full tokens and reading their IDs took 984 / 308 and 745 / 253. The mapper gains below therefore do not depend on removing the current Tenancy observer.

| Work | SQL | PostgreSQL AR | PostgreSQL Orm | MySQL AR | MySQL Orm |
| --- | --- | ---: | ---: | ---: | ---: |
| Token and ability | 1 | 184 / 91 | 161 / 69 | 147 / 86 | 127 / 65 |
| 50 token IDs from full rows | 1 | 843 / 172 | 804 / 142 | 577 / 120 | 548 / 90 |
| 50 ID and user ID pairs, two columns | 1 | 192 / 103 | 148 / 64 | 178 / 100 | 138 / 61 |
| 50 tokens, abilities and 10 users | 2 | 1851 / 999 | 1763 / 898 | 1569 / 973 | 1462 / 871 |
| 50 access tokens and 10 Passport clients | 2 | 532 / 314 | 453 / 219 | 571 / 321 | 496 / 226 |
| 25 roles and 100 grants, including link level | 2 | 1114 / 786 | 590 / 274 | 1118 / 773 | 595 / 254 |
| 50 activities, subjects and causers | 4 → 3 | 975 / 591 | 586 / 288 | 877 / 562 | 524 / 273 |
| Insert, no listener | 1 | 225 / 121 | 203 / 98 | 629 / 113 | 589 / 89 |
| Insert, one listener registered | 1 | 230 / 126 | 203 / 98 | 616 / 117 | 590 / 90 |
| Find and change, no listener | 2 | 360 / 142 | 315 / 100 | 262 / 125 | 231 / 89 |
| Find and change, one listener registered | 2 | 352 / 145 | 307 / 102 | 270 / 134 | 235 / 94 |
| Find and update with a revision check | 2 | 391 / 133 | 342 / 97 | 287 / 123 | 259 / 89 |
| Find, change, commit and invalidate | 2 | 921 / 292 | 861 / 238 | 1669 / 272 | 1618 / 224 |
| Insert, fixture delete, commit and invalidate | 2 | 810 / 245 | 773 / 211 | 1574 / 230 | 1519 / 197 |
| Find, update and read fresh state | 3 → 2 PG, 3 MySQL | 1003 / 276 | 721 / 103 | 1809 / 262 | 1741 / 192 |
| Find and assign the same revision | 1 → 2 | 172 / 81 | 674 / 99 | 152 / 76 | 243 / 89 |

- The dataset used two owners with overlapping IDs, 100 ordinary rows per owner and 100 global clients. These were focused Sanctum, Passport, Permission and Activity Log fixtures. The AR client extended Passport's client. Authorization middleware, password checking and the full packages were not part of these timings.
- Both token paths used one local for repeated JSON keys. Typed projections used a readonly result with two fields. Active Record selected the same fields. The link query carried one grant level per target. The mapper shared a compatible user lookup across the subject and causer of an activity. That saving depends on identical target constraints.
- Plain inserts include rollback to reuse an ID. Changes and transitions ran inside an open transaction. The listener comparison there measures registration of an after-commit callback. The two committed cases include the callback, a real lock and invalidation using the array store. The committed insert includes an identical cleanup delete. Commit latency varied by several milliseconds between runs. Do not infer a commit speedup.
- The fresh-state comparison used a save and writer read in a transaction against an update with returning on PostgreSQL or a locking writer read after an affected update on MySQL. A separate MySQL handler returned three existing fields after incrementing a revision. Answering from memory took 1,553 / 182 µs (two statements). Returning stored state took 1,759 / 263 µs (three statements). These have different guarantees.
- In a separate boolean test, clean save / explicit unchanged assignment / failed transition using `when:` took 175 / 674 / 272 µs on PostgreSQL and 142 / 219 / 217 µs on MySQL. A conditional transition avoided timestamp and effect work. The automatic alternative tested a null-safe comparison for every field. It cut an unchanged PostgreSQL integer assignment from 699 to 273 µs but duplicated bindings and made timestamp, effect and return behavior depend on the fields in a patch.

### Row layout and conversion

100 wide clients with the 30 Passport columns, including six booleans, nullable arrays and two timestamps. All three variants used an explicit select list. CPU in µs includes SQL client work, construction and reading three or ten fields per row. Heap in KB is incremental live PHP memory after fetching 100 rows on the ten-field pass, before reading them.

| Layout | PostgreSQL 3 / 10 | MySQL 3 / 10 | Heap PG / MySQL |
| --- | ---: | ---: | ---: |
| Named array, direct hooks | 180 / 203 | 172 / 191 | 216 / 215 |
| Readonly slots with lazy complex fields | 250 / 257 | 235 / 243 | 134 / 134 |
| Packed array with direct conversion helpers | 175 / 215 | 165 / 205 | 151 / 151 |

The packed layout avoids repeating field names in every row. It costs about 6–7% more CPU than named arrays in the ten-field case. The slots saved another 17 KB but required assigning every field and duplicating the storage declarations for converted fields. A separate packed run with one generic conversion switch cost 258 and 216 µs for ten fields against 230 and 186 for named arrays in that run. Direct helpers narrow that gap. Repeated ID reads alone did not justify slots either. Hydrating from already fetched values and reading each ID ten times cost 49 versus 102 µs on the named and slot variants with PostgreSQL input, 44 versus 97 with MySQL input.

A six-field control used an ID, nullable boolean, backed enum, array, UTC date and binary ULID. With identical direct date and five-bit ULID conversion, a deliberately lean AR control hydrated then read raw attributes and applied the same functions. For 100 pre-fetched rows, reading all fields once took 1,746 / 1,754 µs (AR / packed) with PostgreSQL input and 1,764 / 1,772 with MySQL input. Twice took 3,453 / 3,498 and 3,483 / 3,544. These are conversion-heavy controls, with fixture dates and identifiers. Separate driver probes checked boolean true, false and null, enum values and binary conversion against the existing ULID library.

Direct UTC parsing cost about 2.1 µs for `CarbonImmutable` and 0.7 for `DateTimeImmutable`. A separate check cut 2.03 µs to 0.94 by parsing natively, rejecting errors and warnings, then using `CarbonImmutable::instance()`. UTC dates, seconds, microseconds and comparisons under a frozen clock agreed. The six-field controls used the original parser on both sides. Neither a parsed date nor a decoded array remains attached to a row. With 1,000 live six-column token results in ten pages the mapper held 1.90 MB against 2.60–2.61 MB on AR. This includes the stored JSON.

For a present optional JSON key, `??` took about 26 µs on AR and 13 µs on Orm. Reading two keys in separate expressions cost about 26 µs on either. Reading both through one local cost about 13 µs. Hooks remove the double read within a single optional access. They do not memoize separate expressions.

### Swoole and suspended work

One coroutine HTTP server and eight keep-alive clients in one PHP process. Each request fetched 50 full tokens, read one key from each document through a local, released the lease and held the page over a 2 ms wait. Alternating owners were checked before and after the wait. Median of seven alternating rounds of 288 requests per variant after 48 warmups each. Unlike the earlier HTTP experiment, these figures include the client in process CPU and heap. Compare only within this test.

| Engine | Variant | Requests/s | CPU µs/request | p95 ms | Peak above warm idle MiB |
| --- | --- | ---: | ---: | ---: | ---: |
| PostgreSQL | AR | 1,001 | 949 | 13.22 | 3.98 |
| PostgreSQL | Orm | 1,042 | 901 | 12.60 | 3.71 |
| MySQL | AR | 1,081 | 897 | 11.55 | 3.90 |
| MySQL | Orm | 1,132 | 843 | 11.36 | 3.74 |

In a separate barrier test, 40 coroutines each fetched a token with a roughly 64 KB document and held the row after reading one field and releasing the lease. AR held 3.39 MiB on PostgreSQL and 3.38 on MySQL. Orm held 3.36 MiB on both. This models suspended jobs without a queue transport. The main memory cost is the stored document.

### What the checks covered

- Both drivers returned the executing owner's rows after a context switch. Missing context, a mismatched owner, table, mapping, connection or explicit reader write failed before SQL. A central credential lookup retained the stored owner. A scoped target check inside a transaction rejected an invalid scalar pivot ID before inserting links. An owned upsert used the compound conflict target on PostgreSQL and was refused before SQL on MySQL.
- Two concurrent coroutines racing a revision check produced one winner. A two-field null-safe comparison handled nulls and competing updates but a text comparison under MySQL's `utf8mb4_0900_ai_ci` suppressed a case-only change from `Auser1` to `AUSER1`. Dialect-specific binary comparisons still would not establish domain equality for JSON or encrypted values. Keep transitions explicit.
- A repeatable-read MySQL transaction returned revision 1 on a plain read after another connection committed 2 and the assignment of 2 affected zero rows. A locking read saw 2. More importantly, a lookup after a missed update on both PostgreSQL and read-committed MySQL returned a concurrent insert, even under a lock. The final design returns null on zero. Tested failed transitions issued only the update and skipped effects. Successful transitions returned the row with one statement on PostgreSQL and two on MySQL. Direct bulk deletion, batched revocation, nested rollback, owner-specific cache invalidation and an exception after commit were checked. The committed write survived the exception without retry. AR used `ModelCacheCoordinator::mutate()`. The mapper locked the selected keys on the writer and updated batches within one transaction.
- Unloaded links threw on direct and optional access. Post-fetch loading returned linked snapshots and preserved the reader restriction. Both drivers appended a numeric rank to per-parent limited results. Reading the four requested positions matched all 50 named results, including link data. Direct and nested JSON encoding and native serialization threw. A debug dump exposed only the class. This tests row behavior, not all resource and logging integrations.
- A PHPStan level 10 fixture used real row hooks and a typed query signature. Stock checks caught the wrong ID type, wrong row type, a missing projection field and assignment to a read-only property. Focused rules caught literal filter and write names and types, an owner write, an unknown relation, an incompatible projection, a wrong hook key and a boolean read as a direct scalar. A return-type extension resolved `__PROPERTY__` for direct, nullable and relationship reads. A narrow adjacent-read probe distinguished two repeated outputs from branches and a reassignment. That alone does not justify a general repeated-read warning.
- The prototype used a public constructor, explicit fixture maps and specialized matching for the tested links. It did not implement production access control on construction, complete analysis rules, all relation forms, full cache coordination, every dialect or package integration. A separate constructor probe rejected external construction. Hydrating 100 already fetched rows and reading IDs took 17.5 µs with either a public constructor or a bound batch factory and 20.8 µs with a bound call per row. Complete source policies, generators and production consumers need verification with their real callers. No throughput guarantee follows from these local measurements.

## Specialized table services with conversion on access

Five runs per variant in fresh processes with alternating order and JIT off. The baseline used declared Sanctum and Passport subclasses and focused fixtures for roles, permissions and activities. Both sides used two owners with overlapping keys. The table services matched related keys in specialized code. Native get-only properties read from a private readonly array. The eager control converted two JSON fields and one date on fetch.

### Swoole HTTP

One local HTTP worker, eight clients, 48 warmup requests then 360 measured requests per run. Each request fetched 50 tokens, read one optional key from each roughly 1 KB document through a local variable, released the database lease and kept the rows alive across a 2 ms wait. This measured a handler without the application kernel or middleware. Heap is peak PHP memory above warm idle. CPU excludes the database server.

| Engine | Result | Requests/s | CPU µs/request | p95 ms | Heap MiB |
| --- | --- | ---: | ---: | ---: | ---: |
| PostgreSQL | Active Record | 2,218 | 422 | 4.22 | 2.18 |
| PostgreSQL | Mapper, on access | 2,391 | 371 | 4.15 | 1.96 |
| PostgreSQL | Mapper, eager | 2,013 | 478 | 4.65 | 3.03 |
| MySQL | Active Record | 2,290 | 406 | 4.26 | 2.18 |
| MySQL | Mapper, on access | 2,568 | 350 | 3.85 | 1.96 |
| MySQL | Mapper, eager | 1,994 | 466 | 4.87 | 3.03 |

Eight concurrent tasks each held a 50-row page across database I/O and a barrier, after releasing the decoded local. On PostgreSQL the live heap above idle was 1.22 MiB for Active Record, 1.00 MiB for the lazy mapper and 2.04 MiB for the eager mapper. MySQL was within 0.01 MiB of each. Repeating the batch gave the same held sizes. This isolated suspended work without a queue transport.

### Database calls

Median elapsed / process CPU in µs per operation. Each pair returned matching results and used the same number of SQL statements. The conditional change includes the read and a revision-checked partial update inside an open transaction. Commit latency varied widely, particularly on MySQL.

| Work | SQL | PostgreSQL AR | PostgreSQL mapper | MySQL AR | MySQL mapper |
| --- | ---: | ---: | ---: | ---: | ---: |
| Sanctum token and ability | 1 | 154 / 76 | 125 / 48 | 126 / 73 | 101 / 46 |
| Missing token | 1 | 148 / 67 | 126 / 45 | 110 / 64 | 87 / 41 |
| 50 tokens, 10 clients | 2 | 718 / 411 | 561 / 250 | 711 / 375 | 551 / 215 |
| 25 roles, 100 permission grants | 2 | 1,248 / 801 | 524 / 212 | 1,210 / 788 | 569 / 200 |
| 50 activities, two subject types | 3 | 720 / 422 | 472 / 194 | 656 / 418 | 414 / 178 |
| Read and conditional change | 2 | 295 / 135 | 247 / 93 | 239 / 126 | 203 / 87 |

### Conversion cost

Median µs to construct results and use 50 already fetched PostgreSQL token rows. SQL is excluded. The eager control pays for all three conversions even in the ID-only case.

| Work | AR | On access | Eager |
| --- | ---: | ---: | ---: |
| ID only | 18.8 | 5.2 | 237.5 |
| One JSON key | 159.4 | 146.1 | 237.1 |
| One optional key with `??` | 309.2 | 147.3 | 238.5 |
| One optional key through a local | 159.3 | 145.5 | 234.3 |
| Five independent JSON reads per row | 737.9 | 702.2 | 238.3 |
| One expiry date | 122.0 | 63.7 | 232.7 |

The optional read went through both `__isset` and `__get` on Active Record for a present key. A get hook ran once. Separate property expressions still each decode. Alternating five times between one loaded token and its client cost 5.19 µs on Active Record and 3.57 µs on the lazy mapper. Reading the two arrays into locals once reduced those times to 1.11 and 0.76 µs. Use the shortest useful lifetime for locals.

## Generic constructor mapping

This experiment prepared a constructor map per row class and alternated both variants call by call. Median of three rounds of 150–400 pairs after 40 warmup pairs. Values are PHP user CPU µs per operation, Active Record → mapper. The ordinary rows used eager dates and arrays. Lean rows used native dates and held JSON as text. Mapping 100 tokens cost 491 µs through the generic map and 421 µs with a handwritten constructor call.

| Work | SQL each | PostgreSQL | MySQL |
| --- | ---: | ---: | ---: |
| Authenticate token, load user and update | 3 | 389 → 273 | 363 → 252 |
| Authorize with six client fields and update | 3 | 400 → 261 | 397 → 257 |
| Permission names through two pivots | 3 | 418 → 280 | 404 → 270 |
| 100 users with roles | 2 | 746 → 658 | 737 → 648 |
| Sync roles in a transaction | 4 | 540 → 425 | 1,584 → 1,247 |
| 50 tenant activities, subject and causer, JSON as text | 4 | 1,894 → 1,286 | 1,955 → 1,313 |
| 100 tenant article titles, full eager rows | 1 | 509 → 781 | 460 → 722 |
| Same, lean rows | 1 | 475 → 354 | 466 → 342 |
| Same, both select ID and title | 1 | 342 → 101 | 353 → 102 |

The tenant tests included the current Tenancy package on Active Record. Hydration alone cost about 3 µs per tenant model against 0.19 µs for a plain model. The activity model also used a collection cast. Sharing a compatible user lookup between subjects and causers cut four statements to three, but manual matching made application code longer.

With 40 coroutines suspended for 50 ms, one 60 KB document and one key read per coroutine, the heap per coroutine was 93.9 KiB on Active Record, 454.9 KiB with eager JSON and 94.1 KiB with JSON held as text. A two-field user row retained 163 bytes. A full user model retained 1,366 bytes. A row with two Carbon dates grew from 1,787 to 4,459 bytes after garbage collection, versus 1,115 to 1,227 with native dates. Keeping timestamps unparsed on rows avoids retaining either object.

## Generic mapping with bound hydration and typed projections

Both sides used lean execution-time ownership checks. This mapper converted full rows eagerly and used narrow result classes for partial queries. One warmup preceded five measured serial samples with rotating order. The concurrent measurements counted database operations without HTTP over three rotating 1.2 second rounds with 16 coroutines across eight owners and 12 pooled connections.

| Serial work | SQL each | PostgreSQL CPU µs, AR → mapper | MySQL CPU µs, AR → mapper |
| --- | ---: | ---: | ---: |
| Sanctum full read and real last-use update | 2 | 204 → 155 | 234 → 196 |
| Passport token and client across helpers, AR uses locals | 2 | 165 → 146 | 160 → 143 |
| 20 users with roles and permissions | 3 | 945 → 519 | 937 → 501 |
| 50 activities with subjects and causers, AR uses locals | 4 | 726 → 718 | 679 → 681 |
| API output from 20 documents, AR uses locals | 1 | 441 → 350 | 406 → 316 |

Elapsed time for the activity feed was 1,175 → 1,168 µs on PostgreSQL and 1,177 → 1,198 µs on MySQL. For 60 dates, direct UTC parsing cost about 84 µs against 161 µs for the current conversion. For 20 binary ULIDs, the specialized conversion cost 15.6 µs against 24.3 µs on PostgreSQL input. These differences affect the API comparison.

| Concurrent work | PostgreSQL ops/s, AR → mapper | MySQL ops/s, AR → mapper |
| --- | ---: | ---: |
| Passport across helpers, AR uses locals | 6,133 → 6,722 | 6,241 → 6,930 |
| 20 full documents, read no expensive fields | 9,830 → 3,247 | 10,863 → 3,476 |
| Same output, both select three fields | 11,591 → 13,342 | 12,653 → 13,585 |
| Full documents, three JSON keys, AR uses locals | 5,226 → 3,262 | 5,815 → 3,476 |

On PostgreSQL, 40 suspended coroutines each holding a 62.5 KB document used 3.19 MiB with lazy models and 16.97 MiB with eager rows. Selecting only summary fields used 0.59 MiB and omitted the document. For 20 suspended jobs, releasing the decoded local before waiting used 1.61 MiB with models, keeping it used 9.68 MiB, and keeping eager rows used 8.50 MiB. These costs scale with live results and wait times. A request rate alone cannot predict them.

## Correctness checks that affect the comparison

- The constructor prototype captured the owner while building a query. Executing it in a different context read the earlier owner's data. Updating by a bare key under the new owner could change a different row with the same ID on both databases. Resolving ownership at execution and checking the source of a loaded row before writing addressed distinct problems. Other probes exercised overlapping owners, missing context, rollback and a single winner for a revision-checked update.
- MySQL returned zero for both a missing row and an unchanged update. PostgreSQL returned zero and one respectively. A general affected-count check cannot distinguish these cases across drivers.
- In eleven deliberately invalid examples, level 8 with the existing framework extension caught nine on Active Record. Stock level 8 caught eight on constructor rows, including the unselected field. It missed two invalid writes and a misspelled filter. Native properties alone cannot check column names inside field arrays.
- An uninitialized nullable relation silently fell back under `??`. A get hook could reject an unloaded relation under ordinary reads, `isset`, `empty` and `??`, while accepting loaded null. Default JSON encoding visited public hooks, including secrets and unloaded relations. Native serialization included private storage. Both require explicit output policies.

## Optimizations from 0.4

These checks compare individual choices for the [Orm design](2026-12-24-0640-modernization-orm-design.md#optimizations-to-carry-over-from-04) against 0.4. The earlier shared validation used the declared-column branch. These are separate experiments. Times below are median elapsed µs per operation on PHP 8.5.14 with CLI OPcache on and JIT off, local PostgreSQL 17 and MySQL 9. Compare only within each experiment. Heap figures exclude database memory.

### Feed output

Read 200 posts sharing ten authors, newest first, with two timestamps on each post and author. From SQL through byte-identical JSON, without middleware or a page count. Seven fresh processes on one CPU, reversing order between runs, six warmups then 19 operations per case on a warm Swoole connection. The mapper variants use hand-written field maps and the same 0.4 UTC formatter. Heap is incremental peak PHP allocation in decimal KB.

| Path | Queries | PostgreSQL µs | MySQL µs | Peak KB on both |
| --- | ---: | ---: | ---: | ---: |
| 0.4 models | 2 | 883 | 841 | 525 |
| 0.4 `asArray()` | 2 | 704 | 670 | 258 |
| Packed rows, build author output per post | 2 | 727 | 704 | 353 |
| Packed rows, build author output once per author | 2 | 601 | 579 | 312 |
| Project directly, once per author | 2 | 537 | 515 | 207 |
| Same projection through a left join | 1 | 611 | 615 | 268 |

For one post with a four-field author projection, the join took 171 vs 207 µs on PostgreSQL and 112 vs 163 µs on MySQL. A separate pooled test with a seven-column author reversed the PostgreSQL result, 360 vs 277 µs, while MySQL still favored joining, 166 vs 216 µs. These fixtures differ in more than column count. With 50 distinct authors, adding a second map to the row path cost 1–2% and 2.6 KB. Reuse the existing batch match for pure outputs.

### Relationship and query choices

Separate checks with equal results, seven to nine rounds with rotating or alternating order. Values are before → after. The comparisons isolate the work named in each row. For example, the pivot baseline constructs objects, which 0.4 already avoids for ordinary links.

| Work | PostgreSQL µs | MySQL µs |
| --- | ---: | ---: |
| 50 posts, 50 authors, select 2 of 31 author fields instead of all 31 | 625 → 472 | 575 → 449 |
| 50 tokens sharing 10 clients, join 30 client columns → 3 | 788 → 397 | 531 → 331 |
| 50 results after offset 5,000, join → batched lookup | 3,237 → 1,097 | 6,223 → 2,644 |
| 1,000 rows referencing 50 binary ULIDs, codec round trips → match identical stored bytes | 3,919 → 1,794 | 3,680 → 1,503 |
| 1,000 unchanged pivot links, objects → key-only fetch and indexed comparison | 1,633 → 377 | 2,273 → 483 |
| 100 parents with 100 links each, count ≥ 1 → existence check | 1,170 → 542 | 1,220 → 943 |
| Group 5,000 link pairs, packed batch → packed cursor | 1,378 → 1,768 | 1,553 → 1,962 |
| Empty result, count and page → count only | 225 → 131 | 189 → 102 |
| Known total, count and page → page only | 338 → 163 | 375 → 147 |

The cursor reduced peak PHP heap from 1,351 KB to 141 KB on PostgreSQL and 271 KB on MySQL. It trades time for bounded PHP storage. A single PostgreSQL parent was faster with the count, 171 vs 209 µs. With 50 tokens and ten shared clients the two-query full read took 458 and 406 µs respectively, faster than joining all 30 fields. A simulated delay test on a separate small author fixture also favored one round trip. No single loading strategy won every case.

### Integer lists

PostgreSQL, indexed primary key on 100,000 rows. Count evenly spaced IDs using PDO with emulated and named prepares disabled, three warmups and eight rotating rounds. Only the key type varied between tables. Each case checked the count.

| Key type and list length | Separate parameters | Inline integers | One `bigint[]` parameter |
| --- | ---: | ---: | ---: |
| `integer`, 1 | 84 | 81 | 87 |
| `integer`, 1,000 | 1,626 | 1,333 | 1,124 |
| `bigint`, 1,000 | 1,681 | 2,224 | 1,238 |
| `bigint`, 10,000 | 9,671 | 17,284 | 5,206 |

The relative cost of inline integers reversed between key types. The array won on both at 1,000 keys. A separate 0.4 builder test fetching 1,000 IDs and names took 1,904 / 2,372 / 1,385 µs respectively on PostgreSQL. MySQL took 1,962 µs bound and 1,863 µs inline. These runs do not cover MariaDB, SQLite or every index shape.

Nine further rotating rounds compared a PostgreSQL array literal made from integers with a bound array. At 1,000 keys the literal took 1,145 vs 1,137 µs on `integer` and 1,138 vs 1,137 µs on `bigint`. At 10,000 bigint keys it took 4,938 vs 4,991 µs. The literal preserves the raw builder's binding count. For a single bigint key the existing `IN` took 88.3–90.5 µs vs 91.2–93.5 µs for the literal. Single integer ranges overlapped. Keep the existing single-key SQL.

### PHP work

- Gathering 10,000 distinct keys took 979 µs with an array keyed by ID followed by sorting, compared with 43,782 µs searching a growing list for each ID.
- Releasing each page before building the next cut peak heap from 750 to 386 KB over three synthetic pages of 1,000 rows. Replacing elements in place only reduced it further to 365 KB and took slightly longer.
- Reading integer keys twice from packed slots cost 43 µs and 23 KB for 1,000 parents. A second key list took 45 µs and 44 KB. Conversion changes the comparison. Encoding a binary key as hex once instead of twice took 98 vs 130 µs.
- Preparing 1,000 insert records with a frozen clock took 431 µs formatting per row, 119 µs sharing one formatted timestamp and 73 µs with fields already in the required order. These figures exclude SQL. A separate offset check and direct format took 0.5 µs per UTC value vs 1.2–1.3 µs copying to UTC first.
- Compiling a fixed 31-column select list took 9.2 µs vs 3.2–3.3 µs with quoting already done. The longer SQL still cost about 10 µs more than `*` on a single-row lookup. Explicit columns keep storage positions independent of physical column order.
- Indexing a cached catalog of 3,005 entries and hydrating four matches took 188 µs and retained 349 KB vs 608 µs and 651 KB hydrating everything. Checking 500 canonical integer strings with a checked integer conversion and strict text round trip took 41 µs vs 56 µs with a separate regex.
