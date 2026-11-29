# Plan: Response middleware examples call Response::setHeader(), which does not exist

Issue: [344-response-middleware-examples-call-response-setheader-which-does-not-exist.md](../../issues/344-response-middleware-examples-call-response-setheader-which-does-not-exist.md)

## Overview

Add `Response::setHeader(string $name, string $value): string` to `Tent\Models\Response`, so the documented response-middleware examples (`docs/creating-middlewares.md` and the `Middleware.php` docblock) become valid. `tent` implements and tests the method, including a regression test that runs the documented `AddCorrelationIdMiddleware`. `product-dev-extending` documents the new method in the middleware guide and checks that the examples match the real API.

## Agents involved

- [tent](tent.md)
- [product-dev-extending](product-dev-extending.md)

## Shared contracts

`Tent\Models\Response::setHeader(string $name, string $value): string`

- Headers stay stored as a list of raw lines (`'Name: value'`); `headers()`/`setHeaders()` are unchanged.
- `\r` and `\n` are stripped from both `$name` and `$value` first.
- An empty `$name` (after stripping) throws `\InvalidArgumentException`.
- **Replaces**: every existing line whose name (text before the first `:`, trimmed) matches `$name` case-insensitively is removed. Lines without `:` and other headers are kept, in order. Then `"$name: $value"` is appended, keeping the caller's capitalization.
- The resulting list is re-indexed (`array_values`).
- Returns the sanitized value (like `ProcessingRequest::setHeader()`).
- Repeated headers (e.g. `Set-Cookie`) collapse to a single line. To append another line, use `setHeaders([...$response->headers(), 'Set-Cookie: ...'])`.
- Out of scope: `addHeader()`/`removeHeader()`/`hasHeader()`, refactoring existing header filters or `RedirectMiddleware`.
