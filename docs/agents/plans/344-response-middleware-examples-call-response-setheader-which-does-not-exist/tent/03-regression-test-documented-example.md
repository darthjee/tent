# Regression test for the documented example middleware

Add a support middleware that copies the "Complete Example" `AddCorrelationIdMiddleware` from `docs/creating-middlewares.md`. Use the same `processRequest`/`processResponse` bodies, and put it in the test-support namespace (`Tent\Tests\Support\Middlewares`), like the existing `DummyResponseMiddleware`. Register it in `source/tests/support/loader.php`.

Add a test that:

- builds it with `AddCorrelationIdMiddleware::build([])` and with `['headerName' => 'X-Custom-Id']`;
- runs `processResponse()` on a real `Response` that already has unrelated headers;
- asserts that the header line is present (`X-Correlation-Id: processed` / `X-Custom-Id: processed`) and that the other headers are preserved.

Add a short comment on the support class saying that it mirrors the `docs/creating-middlewares.md` example and must be kept in sync with it.

## Files to Change

- `source/tests/support/middlewares/AddCorrelationIdMiddleware.php`: new support class mirroring the docs example.
- `source/tests/support/loader.php`: `require_once` the new support middleware.
- `source/tests/unit/lib/middlewares/Middleware/DocumentedExampleMiddlewareTest.php`: new regression test.
