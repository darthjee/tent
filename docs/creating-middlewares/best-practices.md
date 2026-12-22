# Best Practices

## When to Use `processRequest` vs `processResponse`

| Goal | Method |
|------|--------|
| Modify headers sent to the backend | `processRequest` |
| Rewrite the request path | `processRequest` |
| Serve from cache (short-circuit) | `processRequest` |
| Add headers to the client response | `processResponse` |
| Cache the backend response | `processResponse` |
| Log or audit response details | `processResponse` |

## Order of Middleware Execution

Middlewares are applied in the order they are listed in the configuration:

- `processRequest` is called in **forward order** (first middleware runs first)
- `processResponse` is called in **forward order** as well (same order as processRequest)

Place middlewares that can short-circuit (like `FileCacheMiddleware`) **before** middlewares that modify the request, so cached responses are served without unnecessary processing.

The exception is a rule using [`CacheStalenessMiddleware`](built-in-middlewares.md#cachestalenessmiddleware): request middlewares skipped by a cache hit are also missing from the refresh, so those the upstream needs (e.g. `Host` or authentication headers) must come **before** `FileCacheMiddleware`. On `default_proxy`, that means `prependMiddlewares`; a custom `Host` requires a `proxy` rule (see [the limitations of the refresh](../guides/tent/middlewares/cache-staleness.md#limitations-of-the-refresh)).

This ordering advice applies within a single `middlewares` list. If a middleware needs to run ahead of a handler's own built-in defaults — for example, before `default_proxy`'s `Host` header rewriting — `middlewares` can't help, since those entries are always appended *after* the handler's defaults. Use the sibling `prependMiddlewares` rule key instead; its entries run *before* the handler's default middlewares while `middlewares` keeps running after them, unchanged. See [Defining Rules](../guides/tent/defining-rules.md) and [Request Handlers — Middleware Order](../request-handlers.md#middleware-order).

Cache guards, such as a middleware that calls `skipCache()`, belong in `prependMiddlewares`: only there do they run before the built-in `FileCacheMiddleware` and fully bypass the cache (read and write). See [Bypass cache from a middleware](../guides/tent/cache-configuration/bypassing.md#bypass-cache-from-a-middleware).

## Output

Every byte of the response must go through the `Response`: its status, headers and body. Change it in `processResponse()`, or build one and pass it to `$request->setResponse()`.

- Anything printed directly (`echo`, `var_dump()`, or a byte order mark or blank line before `<?php` in a configuration or extension file) is discarded, unless `TENT_OUTPUT_GUARD=off`.
- PHP warnings, notices and deprecations are not printed: unless `TENT_OUTPUT_GUARD=off`, Tent turns `display_errors` off, so they go to the error log.
- To find the culprit of stray output, set `TENT_OUTPUT_GUARD=log`: it logs how many bytes were dropped and an excerpt, which may contain sensitive data. For your own debug messages, use `Tent\Log\Logger::debug()`.
- Calling `header()` directly, or writing or streaming straight to the output (`php://output`, `flush()`), is unsupported.
- Do not end the request with `exit` or `die`: Tent treats it as a failure (see below).

See [Stray output](../guides/tent/reference/stray-output.md#stray-output) in the reference.

## Failures

An exception or fatal error escaping a custom middleware, matcher or handler makes Tent answer `500 Internal Server Error`, with `Cache-Control: no-store` and the plain text body `Internal Server Error`, never the exception text. `exit` and `die` get the same answer.

- The `500` replaces the whole response: queued headers are dropped, and the rule's `processResponse()` methods do not run on it.
- `OutputGuard` logs the failure. For an exception or fatal error, it writes the error type and `file:line` at `error` level, and the message at `debug` level. An uncaught exception has the type `E_ERROR`.
- PHP also logs the error itself, message included, whatever `LOG_LEVEL` is. Do not put secrets in exception messages.
- If the headers were already sent, for example after `flush()`, the response is left as is and the failure is only logged.
- With `TENT_OUTPUT_GUARD=off`, none of this applies: PHP decides what the client receives.

To answer with another status, catch the exception in your class and build the `Response` yourself, for example in `processRequest()`:

```php
$request->setResponse(new Response([
    'body' => 'Service Unavailable',
    'httpCode' => 503,
    'headers' => ['Content-Type: text/plain']
]));
```

See [Failed requests](../guides/tent/reference/stray-output.md#failed-requests) in the reference.

## Performance Considerations

- **Cache early**: Place `FileCacheMiddleware` at the start of the middlewares list so cached requests are resolved without forwarding to the backend (see the `CacheStalenessMiddleware` exception above).
- **Keep middlewares lightweight**: `processRequest` runs on every incoming request, so avoid expensive operations like database calls unless necessary.
- **Use specific matchers**: Narrow the conditions under which a middleware applies (e.g., only cache `GET` requests with `200` responses) to avoid unintended behaviour.

[← Back to Creating Middlewares](../creating-middlewares.md)
