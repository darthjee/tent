# Issue: ResponseSender: log a warning when headers were already sent before emitting the response

## Description
#335 added `Tent\Service\OutputGuard`, which buffers and discards stray output printed before `ResponseSender::send()` emits the status and headers. Some cases still escape it: user code closing the guard's buffer early (`ob_end_clean()` beyond its own), mode `TENT_OUTPUT_GUARD=off`, or a handler writing straight to the output. In mode `log`, the guard already warns when its buffer was closed early (*"stray output may have reached the client"*), but it says nothing in modes `discard` and `off`, and never tells where the output started.

## Problem
When output has already been sent, `http_response_code()` and `header()` fail inside `ResponseSender::send()` (`source/source/lib/service/ResponseSender.php`): the upstream status and headers are dropped, and the only trace is PHP's generic *"Cannot modify header information"* warnings (if logged at all). Nothing states clearly that the response was corrupted and where the leak came from.

## Expected Behavior
- When headers were already sent, `ResponseSender::send()` writes exactly one `Logger::warn` line:
  `ResponseSender headers already sent (output started at <file>:<line>); status <code> and <n> headers dropped`
- It then skips `http_response_code()` and every `header()` call (they would only add PHP warnings) and still echoes the body.
- When headers were not sent, behavior is unchanged and nothing is logged.
- The warning fires whatever the `TENT_OUTPUT_GUARD` mode; it is independent of `OutputGuard::reportEarlyClose()` (mode `log` only, unchanged). Both may fire for the same request: one says output *may* have leaked, the other that headers *were* lost and where.

## Solution
- Add a third optional constructor parameter to `ResponseSender`: a headers-sent checker (callable returning whether headers were sent plus file and line, mirroring `headers_sent($file, $line)`), defaulting to PHP's `headers_sent()`, alongside the existing header and status emitters.
- In `send()`, call the checker first; when true, log and skip emission as described above.
- Log message details:
  - level `warn`, consistent with the guard's own warnings;
  - control characters in `<file>` escaped like `OutputGuard::escape()` (`\n`, `\r`, `\t`, `\xNN`) so a path cannot forge log lines — sharing that logic through a small helper is fine as long as `OutputGuard` keeps its no-dependency-at-load-time constraint;
  - an empty `<file>` is logged as `unknown location`;
  - only the status code and header count are logged, never header values (cookies, tokens).
- `ResponseSender` does not read or depend on the guard's mode.

### Scope
- In: `ResponseSender` (check, log, skip emission) and its unit tests; harness assertions.
- Out: any change to `OutputGuard`, `index.php` or `ServerErrorResponder`; preventing the corruption (diagnostic only, complementing #335).

### Backward compatibility & performance
- Optional constructor parameter with a default: existing callers (`index.php`, tests) are unaffected.
- One `headers_sent()` call per request — negligible.

### Testing
- **Unit (`ResponseSenderTest`)** with an injected checker:
  - headers not sent → no log, status and headers emitted as today, body echoed;
  - headers sent → one `warn` line with the expected text, no status/header emitter called, body still echoed;
  - file with control characters → escaped in the log;
  - empty file → `unknown location`.
- **End-to-end (`harness/run.sh`)**: the existing `tent_harness_off` service (guard off, `SmokeOutputMiddleware` echoing before the response) already loses the upstream headers; add an `expect_new_stderr_line` for the new warning there (pointing at `SmokeOutputMiddleware.php`), and assert the guarded services (`tent_harness`, `tent_harness_log`) log no `ResponseSender headers already sent` line.

## Benefits
- Response corruption from leaked output becomes visible in the logs with the exact origin (file:line), in every guard mode.
- Removes the noisy, uninformative PHP header warnings on that path.
