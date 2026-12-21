# Request Handlers

This guide explains the available `RequestHandler` types in Tent, when to use each one, and which options they support.

- [DefaultProxyRequestHandler (`default_proxy`)](request-handlers/default-proxy.md) — the recommended proxy handler, its default middlewares, option table, cache and header-filtering examples.
- [ProxyRequestHandler (`proxy`)](request-handlers/proxy.md) — the lower-level proxy handler, its options and fully custom middleware stacks.
- [Upstream failures and timeouts](request-handlers/upstream-failures.md) — `connect_timeout` / `timeout` and the `502` / `504` responses both proxy handlers synthesize.
- [StaticFileHandler (`static`)](request-handlers/static.md) — serving files from a folder, conditional requests and `304 Not Modified`.
- [Custom Handlers](request-handlers/custom-handlers.md) — the `class` override instead of `type`, and the output rules a custom handler must follow.

---

## Overview

Tent resolves handlers through `RequestHandler::build()`.

Supported handler `type` values are:

- `default_proxy`
- `proxy`
- `static`

You can also provide a custom handler class via the `class` key.

---

## Which Handler Should I Use?

- Use **`default_proxy`** for standard backend proxy rules.
- Use **`proxy`** only when you need full control of middleware behavior.
- Use **`static`** to serve files from a directory.

In most proxy scenarios, `default_proxy` should be your default choice.

---

## Middleware Order

For all handlers, middlewares listed in rule configuration are applied in order.

With `default_proxy`, there is an extra detail:

1. Internal default middlewares are created first (inside the handler constructor)
2. Rule-level middlewares are appended afterward

So rule-level middlewares run **after** the built-in default middlewares.

`prependMiddlewares` entries are inserted *before* the internal default middlewares (step 1), while `middlewares` entries are still appended after them (step 2) — so the full order is: `prependMiddlewares` → internal defaults → `middlewares`.

---

## MissingRequestHandler (404 Fallback)

`MissingRequestHandler` is used internally when no rule matches the request.

It always returns a `404 Not Found` response.

You usually do not configure it directly in rules.
