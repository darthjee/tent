# `FilterQueryParamsMiddleware`

Filters the request's query string against a configured list of parameter names, before it reaches the handler.

```php
[
    'class'  => 'Tent\Middlewares\FilterQueryParamsMiddleware',
    'params' => ['id', 'page'],
    'mode'   => 'allow' // optional, defaults to 'allow'
]
```

- **`params`** (optional) — top-level query parameter names to allow/deny. Defaults to `[]`.
- **`mode`** (optional) — `'allow'` (default) keeps only the listed `params`; `'deny'` removes the listed `params` and keeps everything else. Any other value throws `\InvalidArgumentException`.

Only top-level parameter names are matched — listing `a` matches both `a[]=1` (array-style) and `a[b]=1` (nested-key style). Parameters not present in the query string have no effect, and a request with no query string is left unchanged.

Place it **before** `FileCacheMiddleware` so the cache key (derived by `QueryRequestHasher`) reflects the already-filtered query string. `default_proxy`'s `filter_query_params` option does this automatically — see [Request Handlers](../request-handlers.md#default_proxy--recommended-proxy-handler).

[← Back to Middlewares](../middlewares.md)
