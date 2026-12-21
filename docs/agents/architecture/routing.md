# Routing

## `Configuration` (`source/source/lib/Configuration.php`)

Static rule registry. Rules are defined via `Configuration::buildRule()` in `docker_volumes/configuration/` (not version-controlled). Also exposes `Configuration::reset()` used in tests to clear rules between test cases.

## `RequestProcessor` (`source/source/lib/service/RequestProcessor.php`)

Iterates through registered `Rule` objects and invokes the handler of the first matching rule.

## `Rule` (`source/source/lib/models/Rule.php`)

Holds a list of matchers (URI patterns, HTTP methods) and a handler reference. Matched via `Rule::match()`.

Handler construction (which wires up any handler-specific default middlewares) happens before `RequestHandler::build()` applies rule-level middlewares: the optional `prependMiddlewares` rule key is inserted right after construction — before those defaults — while `middlewares` keeps being appended after them, unchanged.

## Handlers (`source/source/lib/request_handlers/`)

| Type | Class | Notes |
|------|-------|-------|
| `default_proxy` | `DefaultProxyRequestHandler` | **Preferred.** Auto-adds `RenameHeaderMiddleware`, `SetHeadersMiddleware`, `FileCacheMiddleware`. |
| `proxy` | `ProxyRequestHandler` | Lower-level; no automatic middlewares. Use for fully custom stacks. |
| `static` | `StaticFileHandler` | Serves files from a directory. Returns 403/404 for invalid/missing paths. |
| _(fallback)_ | `MissingRequestHandler` | Used internally when no rule matches. Always returns 404. |

See [`request-handlers.md`](../../request-handlers.md) for full options and examples.

## Middlewares (`source/source/lib/middlewares/`)

Implement `processRequest(ProcessingRequest)` and/or `processResponse(Response)`. Built-ins:

| Class | Purpose |
|-------|---------|
| `FileCacheMiddleware` | Cache responses to disk; serve from cache on subsequent requests |
| `CacheStalenessMiddleware` | Serve a stale `FileCacheMiddleware` hit while triggering a background refresh; pairs with `FileCacheMiddleware` (same `location`) and acts in the response phase on cache hits |
| `SetHeadersMiddleware` | Set or override request headers |
| `SetPathMiddleware` | Rewrite the request path |
| `RenameHeaderMiddleware` | Rename a request header (copy value to new name, remove original) |
| `RedirectMiddleware` | Rewrite request path using regex and return a 302 redirect |

See [`creating-middlewares.md`](../../creating-middlewares.md) for how to build custom middlewares.

## Matchers (`source/source/lib/matchers/`)

| Class | Matches on |
|-------|-----------|
| `ExactRequestMatcher` | Exact URI string |
| `BeginsWithRequestMatcher` | URI prefix |
| `EndsWithRequestMatcher` | URI suffix |
| `RegexRequestMatcher` | URI regex pattern |
| `StatusCodeMatcher` | HTTP response status code (exact or pattern like `"2xx"`) |
| `ResponseHeaderMatcher` | Response header value |
| `RequestMethodMatcher` | HTTP method (GET, POST, …) |
| `NegativeMatcher` | Inverts any other matcher |

See [`adding-request-matchers.md`](../../adding-request-matchers.md) for how to add new matchers.

## Configuration Rules Pattern

Rules live in `docker_volumes/configuration/configure.php` (or individual files under `docker_volumes/configuration/rules/`). This directory is **not version-controlled**.

```php
Configuration::buildRule([
  'handler' => [
    'type' => 'default_proxy',  // 'default_proxy' preferred; also 'proxy', 'static'
    'host' => 'http://api:80'
  ],
  'matchers' => [
    ['method' => 'GET', 'uri' => '/persons', 'type' => 'exact'],
    // type: 'exact', 'begins_with', 'ends_with', 'regex'; method: any HTTP verb
  ],
  'prependMiddlewares' => [
    // optional; same shape as 'middlewares' below, but inserted BEFORE
    // the handler's own default middlewares (e.g. default_proxy's
    // RenameHeaderMiddleware/SetHeadersMiddleware/FileCacheMiddleware)
    [
      'class' => 'Tent\\Middlewares\\SetHeadersMiddleware',
      'headers' => ['X-Api-Key' => 'secret']
    ]
  ],
  'middlewares' => [
    // appended AFTER the handler's default middlewares (unchanged behavior)
    [
      'class' => 'Tent\\Middlewares\\FileCacheMiddleware',
      'location' => './cache',
      'matchers' => [
        ['class' => 'Tent\\Matchers\\StatusCodeMatcher', 'httpCodes' => [200]]
      ]
    ],
    [
      'class' => 'Tent\\Middlewares\\SetHeadersMiddleware',
      'headers' => ['Host' => 'backend.local']
    ]
  ]
]);
```

[← Back to Architecture](../architecture.md)
