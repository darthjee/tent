# OutputGuard completion tracking and handleShutdown

Implement the failure path. `discard()` becomes the "request completed" marker, and `handleShutdown()` decides, from that marker, `error_get_last()` and `headers_sent()`, whether to drain, emit the 500 and log. The exact rules and log strings are in [plan.md](../plan.md#shared-contracts).

- New private flags: `$completed` (set by `discard()`) and `$shutdownHandled`.
- Constant `FATAL_ERRORS = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR`, plus a private map from type to name (`E_ERROR` → `'E_ERROR'`, …).
- `closeBuffers(bool $reportEarlyClose = true)`. The failure path passes `false`, because an OOM wipes every buffer itself, and that must not be logged as "closed before the response was sent".
- `public function handleShutdown(?array $lastError): void`:
  1. `$this->reserve = null;` (first statement, to free memory after an OOM).
  2. Return if `MODE_OFF`, if the guard never started, or if `$shutdownHandled`; then set `$shutdownHandled = true`.
  3. `$fatal = $lastError !== null && ($lastError['type'] & self::FATAL_ERRORS) !== 0`.
  4. If `$completed && !$fatal`, return. This is the success path, and a leftover `E_WARNING` is ignored.
  5. If not completed: `$this->closed = true; $this->closeBuffers(false);`. This drains any user buffers above the guard into it, drops everything, and runs `reportDiscarded()` in `log` mode. Also call `reportInvalidValue()`.
  6. `$sent = ($this->headersSent)();`. If `!$sent`, call `$this->responder->respond()`.
  7. Log the error line, choosing between "request failed: <TYPE> in <file>:<line>" and "request ended before the response was sent", with the suffix "; answered 500" or "; headers already sent, response left as is". When `$fatal`, also log the debug `OutputGuard failure message: …` line with `escape()` and the 200-byte truncation (`EXCERPT_BYTES`, `…(truncated)`). Reuse the existing excerpt helpers where possible.
- Keep the code allocation-light: no `Response` / `Request` objects, and only short string concatenation.

Tests (`OutputGuardTest`, using the helper from step 02, calling `handleShutdown()` directly):

1. **Completed request** (`discard()` called):
   - `null` → nothing;
   - an `E_WARNING` array → nothing;
   - `E_ERROR` with headers unsent → responder called and an error line ending in `answered 500`;
   - `E_ERROR` with headers sent → no responder, and the `headers already sent` line.
2. **Not completed:**
   - `null` → buffers back to the base level, responder called, the "request ended before the response was sent; answered 500" line, no debug line;
   - `E_ERROR` with a message containing `\n` and longer than 200 bytes → error line with type and `file:line` and **not** the message; the debug line escaped and truncated;
   - headers sent → no responder.
3. **Buffers:**
   - a user buffer opened above the guard is drained, with `expectOutputString('')` apart from the responder body;
   - the guard's buffer already closed by hand before `handleShutdown()` (simulating OOM) → no early-close warn line, responder still called.
4. **Modes:**
   - `MODE_LOG` with stray output → `discarded N bytes` warn + excerpt debug + failure lines;
   - `MODE_DISCARD` → failure lines only;
   - `MODE_OFF` → nothing, not even after `start()`.
5. **Repeat calls:** `handleShutdown()` called twice gives a single responder call and a single set of lines.
6. **Fallback logger:** with `loggerAvailable` false, the failure lines go to the fallback sink with `[ERROR]` / `[DEBUG]` prefixes.

Use `expectOutputString('Internal Server Error')` wherever the responder runs with the real echo (the injected closures only replace the header and status calls).

## Files to Change

- `source/source/lib/service/OutputGuard.php`: flags, `FATAL_ERRORS`, `closeBuffers()` parameter, `handleShutdown()`, log lines.
- `source/tests/unit/lib/service/OutputGuardTest.php`: the `handleShutdown()` cases above.
