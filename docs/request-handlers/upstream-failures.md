# Upstream failures and timeouts

Both `proxy` and `default_proxy` accept `connect_timeout` (default `5` seconds) and `timeout` (default `30` seconds). They configure the default cURL client only; an injected `httpClient` is still wrapped by the failure handling below, but is responsible for its own timeouts.

These options and the failure handling below cover the handler's own upstream requests, not the refresh of [`CacheStalenessMiddleware`](../guides/tent/middlewares/cache-staleness.md#limitations-of-the-refresh), which keeps the stale entry when it [fails](../guides/tent/middlewares/cache-staleness.md#failed-refreshes).

When the backend cannot be reached or does not answer in time, Tent no longer returns an empty `200`:

- Transport failure (connection refused, DNS failure, reset, or no HTTP status at all) → `502 Bad Gateway`
- Timeout (connect or total) → `504 Gateway Timeout`

The response has an empty body and no upstream headers. The synthesized status goes through the rule's response middlewares like any other response, so a `StatusCodeMatcher` with `5xx` matches it. It is not cached under the default `cacheCodes` (`['2xx']`). Each failure logs a warn-level line with the method, the upstream URL without its query string, the cURL errno and the cURL error message.

```php
Configuration::buildRule([
    'handler' => [
        'type' => 'default_proxy',
        'host' => 'http://api:80',
        'connect_timeout' => 2,
        'timeout' => 10
    ],
    'matchers' => [
        ['method' => 'GET', 'uri' => '/persons', 'type' => 'exact']
    ]
]);
```

[← Back to Request Handlers](../request-handlers.md)
