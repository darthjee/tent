# Product-dev-extending Plan: Response middleware examples call Response::setHeader(), which does not exist

Main plan: [plan.md](plan.md)

## Shared contracts

You can rely on `tent` providing `Tent\Models\Response::setHeader(string $name, string $value): string`, as specified in [plan.md](plan.md#shared-contracts). It replaces every existing header with that name (case-insensitive), strips CR/LF, throws `\InvalidArgumentException` on an empty name, and returns the value. Repeated headers collapse to one line; appending uses `setHeaders([...$response->headers(), '...'])`.

## Implementation Steps

### Step 1 — Document Response::setHeader() in the middleware guide

In `docs/creating-middlewares.md`, section "5. Implement Response Processing", add a short list of the `Response` methods available to `processResponse()`, mirroring the `ProcessingRequest` list in section 3:

- `$response->setHeader(string $name, string $value)`: set or replace a response header. Every existing line with that name (case-insensitive) is replaced, so repeated headers such as `Set-Cookie` collapse to one line.
- `$response->headers()` / `$response->setHeaders(array $headers)`: read or replace the raw header lines. Include a one-line example of appending a repeated header: `$response->setHeaders([...$response->headers(), 'Set-Cookie: a=1']);`.
- `$response->setBody(string $body)` / `$response->setHttpCode(int $code)`.

### Step 2 — Check the examples against the real API

Re-read the section 5 example (`X-Powered-By`) and the "Complete Example" (`AddCorrelationIdMiddleware`) against the new `Response::setHeader()` signature. They should now be valid as written, so change them only if they have drifted. Keep the "Complete Example" identical to `source/tests/support/middlewares/AddCorrelationIdMiddleware.php` (added by `tent`), apart from the namespace.

## Files to Change

- `docs/creating-middlewares.md`: add the `Response` method list in section 5 and check both examples.

## Notes

- Documentation only. No CI job covers `docs/`.
- Do not document `addHeader()`/`removeHeader()`. They are out of scope.
