# Differences from upstream

- `ViewFinderInterface` includes `prependLocation()`, `getPaths()` and `getHints()` so callers can prepend locations and read the registered paths and namespace hints. Extending `FileViewFinder` supplies these methods.
- `Blade::component()` accepts the component alias before the class name: `Blade::component('package-alert', Alert::class)`.
- A `View` passed as section content is rendered before the content is stored, so later changes to that `View` instance do not affect the section.
- Dynamic `with` methods on a view, such as `withTitle()`, are not supported and throw a `BadMethodCallException`. Call `with('title', $value)` instead, so a misspelled method name is an unknown method rather than a new view parameter.
- A `RecordNotFoundException` or `RecordsNotFoundException` thrown while a view renders is wrapped in a `ViewException` like any other error. Laravel passes both through unwrapped so its exception handler can turn them into a 404 response, which Hypervel's handler does not do.
