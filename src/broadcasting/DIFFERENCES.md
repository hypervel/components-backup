# Differences from upstream

- The outgoing channel formatter and incoming channel authorizer are also worker-wide and should be configured during worker boot.
- `Broadcaster::retrieveUser()` takes an optional third `$options` argument holding the matched channel's options. Custom broadcasters that override it must add the parameter.
- Custom drivers may opt into Hypervel's connection pooling through the broadcast manager.
- The default Pusher/Reverb client rejects Guzzle's `max_host_connections` and `max_total_connections` options because enforcing them across coroutines requires an unsafe shared multi-handler. Bound broadcast concurrency or use rate limiting instead.
- Mercure uses a standalone HTTP hub. FrankenPHP's in-process `mercure_publish()` integration is not available under Swoole. Set [`topic_prefix`](https://hypervel.org/docs/broadcasting#mercure) if your hub requires a prefix other than `https://hypervel.alt/echo/`.
- The broadcast service provider does not implement Laravel's `DeferrableProvider` marker because Hypervel has no deferred service provider mechanism.
- Channel authorization callbacks have no model binding. A callback or channel class `join()` method that type-hints an Eloquent model after the user throws a `LogicException`: take the wildcard value and query for the model. `Broadcaster::resolveBinding()`, `resolveExplicitBindingIfPossible()`, `resolveImplicitBindingIfPossible()` and `binder()` are omitted.
- A wildcard value given to a callback parameter typed `int` is passed as an integer, and authorization is denied when the value is not the plain form of a whole number. A `float` parameter takes a plain number, a `bool` parameter takes `1` or `0`, and a parameter typed as a backed enum takes the matching case in the same way. Laravel passes the string, which is a `TypeError` under strict types.
