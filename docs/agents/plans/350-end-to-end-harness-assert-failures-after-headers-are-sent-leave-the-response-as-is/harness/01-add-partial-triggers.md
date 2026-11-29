# Add the flush- and stream- triggers to SmokeOutputMiddleware

Extend `harness/configuration/SmokeOutputMiddleware.php` so that a request for `/__harness/fail/flush-<kind>` or `/__harness/fail/stream-<kind>` sends a head before failing like `<kind>`. As today, a trigger fires only when its exact name is allowlisted in `TENT_HARNESS_FAIL`.

## What to do

1. **Constants**:
   - `PARTIAL_BODY = "tent harness partial body\n"`, a harmless fixed text distinct from `MARKER`.
   - `PARTIAL_HEADER = 'X-Tent-Harness-Partial'`.
   - `PARTIAL_STATUS = 203`.
   - The kind lists of each family: `flush` takes `exception`, `error`, `fatal`, `oom`, `swallow` and `exit`; `stream` takes `exception`, `error`, `fatal` and `oom`.
2. **Dispatch**: in `fail()` (or a small wrapper called from the same loop in `processRequest()`), recognise `flush-<kind>` and `stream-<kind>`. An unknown family, or a kind the family does not list (e.g. `stream-exit`, `flush-foo`), does nothing, exactly like an unknown trigger today. It must send no head: check the kind *before* touching the output.
3. **`sendHead(string $family)`**: calls `http_response_code(self::PARTIAL_STATUS)`, `header('Content-Type: text/plain')` and `header(self::PARTIAL_HEADER . ': ' . $family)`.
4. **`flush-<kind>`**: `sendHead('flush')`, then `flush()`, then `$this->fail($kind)`. The guard's buffer stays open, so the stray echo and anything `swallow` and `exit` print afterwards (`MARKER`) stay in it and are dropped at shutdown.
5. **`stream-<kind>`**:
   1. Unwind every output buffer: `while (ob_get_level() > 0) { if (!ob_end_flush()) { break; } }`. Stopping on false avoids an endless loop on a non-removable buffer, as `OutputGuard::closeBuffers()` does. The guard's `capture()` drops what it held.
   2. `sendHead('stream')`, then `echo self::PARTIAL_BODY;` and `flush()`.
   3. `$this->fail($kind)`.
6. **Docblocks**: the class docblock describes both families next to the existing trigger list. It says that `stream-` deliberately takes the guard's buffer away and therefore has no `swallow` or `exit` variant (their `MARKER` would reach the client), and that the head is sent before the failure.

## Verify the flush() assumption first

Before writing the `run.sh` side, check on the production verify image that a bare `flush()` makes `headers_sent()` true under mod_php while the guard's buffer is still open. For instance, run a throwaway harness and request `flush-exception` on `tent_harness`. The client must get `203` and the guard's line must say `headers already sent, response left as is`. If it does not hold:

- drop the `flush-` family from the middleware and from the next steps;
- tell the architect, so that infra lists only the `stream-*` items and the PR description records why.

## Files to Change

- `harness/configuration/SmokeOutputMiddleware.php`: the constants, the dispatch of `flush-<kind>` and `stream-<kind>`, the `sendHead()` and unwind helpers, and the docblocks.
