# Differences from upstream

- Forced root generation is not supported. Hypervel uses request-scoped `URL::useOrigin()` overrides instead of Laravel's global forced root state, so Wayfinder generates relative URLs with the configured `app.url` base path and explicit route domains.
- Route parameters are typed from the controller method parameter of the same name, since Hypervel has no route model binding. A route parameter with no same-named method parameter accepts `string | number | boolean`. The generated functions do not accept a model-shaped object such as `{ id: 1 }` or a binding field key such as `{ slug: 'my-post' }`, and the `--skip-database` option is omitted because the database is never read.
