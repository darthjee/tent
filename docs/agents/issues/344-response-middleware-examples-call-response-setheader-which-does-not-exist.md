# Issue: Response middleware examples call Response::setHeader(), which does not exist

## Description

Middlewares can modify a response by overriding `processResponse(Response $response)`. The documented examples add a response header with `$response->setHeader(...)`:

- [`docs/creating-middlewares.md`](https://github.com/darthjee/tent/blob/main/docs/creating-middlewares.md): the "Implement Response Processing" step and the "Complete Example" (`AddCorrelationIdMiddleware`)
- [`source/source/lib/middlewares/Middleware.php`](https://github.com/darthjee/tent/blob/main/source/source/lib/middlewares/Middleware.php): the `AddPoweredByHeaderMiddleware` docblock example

## Problem

`Tent\Models\Response` has no `setHeader()` method. It only offers `headers()` and `setHeaders(array $headers)`, which work on whole header lines. `setHeader()` exists on `ProcessingRequest`, not on `Response`.

Anyone copying one of these examples gets a fatal error:

```text
Error: Call to undefined method Tent\Models\Response::setHeader()
```

## Expected Behavior

The documented response-middleware examples run as written: `$response->setHeader('X-Correlation-Id', 'processed')` sets (or replaces) that header on the outgoing response instead of raising `Call to undefined method Tent\Models\Response::setHeader()`.

## Solution

Add a `setHeader(string $name, string $value)` method to `Tent\Models\Response`, so the existing examples become valid and the header API reads the same for requests and responses.

- `Response` keeps storing headers as raw header lines (`'Name: value'`), unlike `ProcessingRequest`, which uses a `name => value` map.
- `setHeader()` **replaces**: it removes every existing line whose header name matches `$name` (case-insensitively), then appends `"$name: $value"`. It returns the (sanitized) value, matching `ProcessingRequest::setHeader()`.
- The examples in `docs/creating-middlewares.md` (the "Implement Response Processing" step and `AddCorrelationIdMiddleware`) and in the `Middleware.php` docblock (`AddPoweredByHeaderMiddleware`) then work as written. Check them and adjust only if needed.

### Edge cases

- **Repeated headers (e.g. `Set-Cookie`)**: `setHeader()` replaces *all* matching lines. This is intended ("set" means replace) and must be stated in the method docblock and in `docs/creating-middlewares.md`. To append another line of a repeated header, use `setHeaders([...$response->headers(), 'Set-Cookie: ...'])`. A separate `addHeader()` is out of scope.
- **Name matching**: split each existing line on the first `:`, trim the name, and compare case-insensitively, the same way as `AllowedHeaderFilter`/`ExcludedHeaderFilter`. Existing lines without a `:` are left untouched.
- **Non-sequential keys**: `CurlUtils::parseResponseHeaders()` uses `array_filter`, so upstream header arrays can have gaps in their keys. `setHeader()` re-indexes the result (`array_values`), so headers stay a clean list.
- **Formatting**: the new line is written as `"$name: $value"`, keeping the caller's capitalization, with no other normalization.
- **Empty name**: throw `InvalidArgumentException` rather than writing a `": value"` line.
- **CR/LF**: strip `\r` and `\n` from both name and value (as `RedirectMiddleware` already does for `Location`), which prevents header injection.

Only fixing the docs (using `headers()`/`setHeaders()`) was considered and rejected: the examples would be more verbose, and the request and response APIs would stay inconsistent.

### Scope

In scope:

- `Response::setHeader()` with the behavior above, plus its docblock.
- Checking and, if needed, adjusting the three examples: the "Implement Response Processing" step and `AddCorrelationIdMiddleware` in `docs/creating-middlewares.md`, and `AddPoweredByHeaderMiddleware` in the `Middleware.php` docblock.
- Documenting `$response->setHeader(string $name, string $value)` in the API list of `docs/creating-middlewares.md`, next to the existing `$request->setHeader()` entry, including the replace-all behavior.

Out of scope:

- `addHeader()` / `removeHeader()` / `hasHeader()` on `Response`.
- Changing how `Response` stores headers (it stays a list of raw header lines, not a map).
- Refactoring `AllowedHeaderFilter`, `ExcludedHeaderFilter` or `RedirectMiddleware` to use the new method.
- A wider docs audit: every other `$request->…()` / `$response->…()` call in `docs/*.md` and the `Middleware.php` docblock was checked and exists.

### Backward compatibility

Purely additive. `headers()`, `setHeaders()` and how headers are stored, cached and sent are unchanged. The built-in subclasses (`ForbiddenResponse`, `NotModifiedResponse`, `MissingResponse`) define no `setHeader()` and simply inherit it. There is no `__call` on `Response`/`SimpleModel`, so no existing call changes behavior (today it is a fatal error). The only theoretical risk is a developer's own `Response` subclass that already declares an incompatible `setHeader()`; mention it in the PR description.

### Testing

Unit tests for `Response::setHeader()` in `source/tests/unit/lib/models/ResponseTest.php`:

- adds a header when none exists;
- replaces an existing header matched case-insensitively, using the caller's capitalization in the new line;
- replaces all lines of a repeated header (several `Set-Cookie` lines become one);
- leaves headers with other names, and lines without a `:`, untouched and in their original order;
- returns a list with sequential keys even when the input array had gaps;
- strips `\r` / `\n` from name and value;
- throws `InvalidArgumentException` for an empty name;
- returns the value.

Plus one test that runs the documented `AddCorrelationIdMiddleware` (as written in `docs/creating-middlewares.md`) against a real `Response` and checks that the header is present, as a regression test for this issue.

No harness changes: this is a pure model change.

## Benefits

- Developers can copy the documented middleware examples without hitting a fatal error.
- Requests and responses share the same `setHeader($name, $value)` API, so headers are easier to manipulate in middlewares.
