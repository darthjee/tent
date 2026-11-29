# index.php without finally, and loader wiring

Restructure the entry point so the guard's buffer stays open on any failure, and load `ServerErrorResponder` before the loader.

`source/source/index.php` becomes:

1. `require_once __DIR__ . '/lib/service/ServerErrorResponder.php';` then `require_once __DIR__ . '/lib/service/OutputGuard.php';`
2. `$guard = OutputGuard::fromEnvironment(); $guard->start();`
3. `require_once __DIR__ . '/loader.php';`
4. `send_response()` as today.
5. **No `try`/`finally`**: require `configuration/configure.php` when present, `$request = new Request();`, `$response = RequestProcessor::handleRequest($request);`, `$guard->discard();`, `send_response($response);`.
6. A comment saying why there is no `finally`: on failure the buffer must stay open, so that PHP's "Uncaught …" message and any operator handler output are dropped, and the guard's shutdown handler answers 500.

`source/source/loader.php`: add `require_once __DIR__ . '/lib/service/ServerErrorResponder.php';` next to the existing `OutputGuard.php` line (~78), so the test bootstrap and other entry points get it.

Not unit-testable (real SAPI behavior). It is verified end to end by #346. Make sure the existing suite still passes, since `source/tests/support/loader.php` loads `loader.php`.

## Files to Change

- `source/source/index.php`: drop `try`/`finally`, require `ServerErrorResponder.php`.
- `source/source/loader.php`: require `ServerErrorResponder.php`.
