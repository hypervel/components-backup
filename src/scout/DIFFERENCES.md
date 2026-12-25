# Differences from upstream

- Algolia 4 is the only supported Algolia client.
- The Typesense driver requires `typesense/typesense-php` 6.1.1 or later so Scout can supply a coroutine-safe logger.
- Numeric values passed to Algolia `where`, `whereIn`, and `whereNotIn` compile as numeric comparisons; numeric-looking strings remain facet values.
- Without a queue, indexing is deferred until after the HTTP response is sent, and runs immediately outside a request.
- Pausing search syncing with `withoutSyncingToSearch()` or `disableSearchSyncing()` applies only to the current coroutine, so other requests keep indexing. See [Pausing Indexing](https://hypervel.org/docs/scout#pausing-indexing).
- `MeilisearchEngine::generateTenantToken()` takes the search rules, the parent key's UID, the key itself and an optional expiry. Laravel's engine forwards the call to the Meilisearch client, whose method takes the UID, the search rules and an options array. See [Tenant Tokens](https://hypervel.org/docs/scout#meilisearch-tenant-tokens).
- `scout:delete-all-indexes` refuses to run without a configured Scout prefix unless you pass `--force`.
- `SearchableScope` is removed. The `searchable()` and `unsearchable()` query macros are registered on the Eloquent builder, since a global scope cannot add builder methods in Hypervel. Calling them on a query for a model that is not searchable fails.
- The service provider registers the searchable macros once at boot through `Scout::registerSearchableMacros()`. Laravel's `Searchable::registerSearchableMacros()` instance method, which each searchable model calls when it boots, is removed: the macros are the same for every model, and registering them while a request first touches a model changes them for the whole worker.
- The protected `usesSoftDelete()` helpers of `ModelObserver`, `Searchable` and the Algolia, Meilisearch, Typesense and Turbopuffer engines are removed. A subclass that called one calls `isSoftDeletable()` on the model class, which every model has.
