# Issue: End-to-end harness: assert failures after headers are sent leave the response as is

## Description

#346 extends the end-to-end harness with failure triggers (`exception`, `error`, `fatal`, `oom`, `swallow`, `exit`) selected by `GET /__harness/fail/<trigger>`. All of them fire in `SmokeOutputMiddleware::processRequest()`, before `ResponseSender` emits anything, so they exercise the `OutputGuard` path that answers a clean 500.

## Problem

`OutputGuard::answerFailure()` has a second branch: when the headers were already sent, it logs `OutputGuard request failed: ...; headers already sent, response left as is` and does not try to answer a 500. No end-to-end check exercises that branch against the real SAPI. The PHPUnit suite only covers the decision logic, and `header()` / `headers_sent()` do not behave like the real thing under the CLI.

## Expected Behavior

When a request fails after its status and headers were already sent, the production image leaves the response as it was sent: the client receives the head the request sent, followed by the body bytes already written and nothing after them. No 500, no second status line or header block, no diagnostic, no marker and no path reaches the client. `OutputGuard` logs `...; headers already sent, response left as is`, and the service keeps answering normally. The end-to-end harness proves this against the real SAPI (mod_php), on every guarded harness service.

## Solution

### Why the obvious triggers do not reach the branch

- **A response middleware** runs inside `RequestProcessor::handleRequest()`, before `$guard->discard()` in `index.php`. The guard's buffer is still open and nothing has been sent, so a failure there takes the "answered 500" path #346 already covers.
- **A failure inside `ResponseSender::send()`** cannot be reached from configuration. `send_response()` is defined in `index.php`, and nothing between `header()` and `echo $body` can be hooked to fail on demand.
- **Shutdown functions or destructors** registered by the harness run after the guard's own shutdown handler, so the guard would never observe the failure.

What is reachable, and realistic, is a request middleware that sends the head itself and then fails. Two variants are covered, because they leave the guard in different states.

### Trigger mechanism

`SmokeOutputMiddleware` gains two families of triggers. They are requested as `GET /__harness/fail/<family>-<kind>`, and each one is allowlisted individually in `TENT_HARNESS_FAIL`. Both families first set the same distinctive head, so the client can tell that the head it receives is the trigger's and not a 500 answered by the guard: `http_response_code(203)`, `header('Content-Type: text/plain')` and `header('X-Tent-Harness-Partial: <family>')`.

**`flush-<kind>`: bare `flush()`, guard buffer intact.** This is the case the operator docs name ("if the headers were already sent, for example after `flush()`").

1. Set the head, then call `flush()`. `flush()` ignores the `ob_*` buffers, and under mod_php the apache2handler flush sends the headers even when no body has reached the SAPI, so `headers_sent()` becomes true. This is still to be verified during planning. If it does not hold, the family is dropped and the reason recorded.
2. Reuse the existing `fail(<kind>)` for all six kinds: `exception`, `error`, `fatal`, `oom`, `swallow` and `exit`. The guard's buffer is still open, so everything printed afterwards is dropped, including the `MARKER` printed by `swallow` and `exit`.

**`stream-<kind>`: unwind, partial echo, flush.** This is a streaming middleware that takes the guard's buffer away.

1. Unwind every output buffer: `ob_end_flush()` down to level 0, stopping when it returns false on a non-removable buffer, as the guard itself does. The guard's `capture()` drops whatever it held, including the stray output emitted before.
2. Set the head, echo a harmless partial body (a fixed text distinct from `MARKER`), then `flush()`. The production image leaves `output_buffering` at 0, so the head and the partial body really reach the client.
3. Reuse `fail(<kind>)` for `exception`, `error`, `fatal` and `oom` only. `swallow` and `exit` get no `stream-` variant: with the guard's buffer gone, the `MARKER` they print would reach the client and the guard could not prevent it.

In both families, the guard is not `completed` at shutdown. `abandonBuffers()` runs, and `answerFailure()` sees `headers_sent() === true`, so it does not answer a 500. It logs `OutputGuard request failed: <type> in <location>; headers already sent, response left as is` for a PHP error, or `OutputGuard request ended before the response was sent; headers already sent, response left as is` for `flush-swallow` and `flush-exit`. The second message is slightly inaccurate here, since the head was sent, but it is today's wording and is asserted as such.

### Testing strategy

The change is harness-only and the PHPUnit suite is untouched. `harness/run.sh` gains a `check_partial_failure`, run for each `flush-<kind>` and `stream-<kind>` trigger on every service whose `TENT_HARNESS_FAIL` allows it.

Client view, for each request:

- The response ends cleanly: `fetch()` keeps treating a non-zero curl exit as a failure. After a fatal error mod_php still ends the request, so Apache should close the stream properly. If a kind (e.g. `oom`) turns out to cut the stream, the plan documents it and relaxes the check for that kind only.
- The head is the trigger's:
  - status `203`;
  - `Content-Type: text/plain`, with PHP's default charset appended (via `with_php_default_charset`);
  - `X-Tent-Harness-Partial: flush` or `stream`.
- Exactly one status line and one header block in the raw response.
- The body matches byte for byte:
  - empty for `flush-<kind>`;
  - exactly the partial text for `stream-<kind>`.

  An exact match proves that nothing was appended after the head: neither the server error fixture, nor the stray output, nor a diagnostic.
- The body lacks `MARKER`, the trigger's leak token, `Uncaught`, `Fatal error`, `Stack trace` and absolute paths (`/var/www`, `/home/app`).
- The service is still healthy afterwards (`check_still_healthy` on `/json`).

Log, on `tent_harness` and `tent_harness_log`:

- Exactly one guard error line, with the right outcome: `OutputGuard request failed: <type> in <file>:<line>; headers already sent, response left as is` for a PHP error, and `OutputGuard request ended before the response was sent; headers already sent, response left as is` for `flush-swallow` and `flush-exit`.
- No `ResponseSender headers already sent` warning: the sender never ran.
- No leak in the guard's lines, as in #346: no `MARKER` or leak token in the guard lines on `tent_harness`, nor in the guard error lines on `tent_harness_log`.
- On `tent_harness_log`, the guard's warning reporting the stray output it discarded. That is the 16 bytes of stray echo, plus, for `flush-swallow` and `flush-exit`, the `MARKER` line they printed into the guard's buffer.
- On `tent_harness_log`, for `stream-<kind>`, no `OutputGuard buffer was closed before the response was sent` warning. This is today's behaviour, see Edge cases.

### Edge cases

- **Stray output before the trigger**: the services emit `warning,echo` before the trigger runs. The echo goes into the guard's buffer, which drops it, either at shutdown (`flush-`) or in `capture()` during the unwind (`stream-`). The warning never reaches the body, because the guard forces `display_errors` off. That includes the dev guarded service, whose base image has `display_errors` on.
- **Non-removable buffer**: the `stream-` unwind loop stops when `ob_end_flush()` returns false, instead of looping forever.
- **When the headers count as sent**: with `output_buffering` at 0, mod_php hands the headers to Apache on the first unbuffered write (`stream-`) or on `flush()` (`flush-`, to be verified), and `headers_sent()` reports exactly that. `flush()` then pushes them to the client.
- **Compression**: the harness client sends no `Accept-Encoding`, so Apache's `mod_deflate` does not rewrite or hold back the response.
- **Fatal kinds after the head**: `fatal` (time limit) and `oom` run after the head is sent. The guard frees its memory reserve in its shutdown handler, as for #346, so the `oom` log line is still written. Apache still ends the request cleanly, which the clean-end check verifies.
- **Early buffer close not reported on the failure path**: the shutdown handler calls `closeBuffers(false)`, which suppresses the guard's "buffer was closed before the response was sent" warning on every failure, although that is only needed after an out of memory error. For `stream-<kind>`, the harness asserts today's behaviour (no such warning). Changing it is tracked in #352, which updates this assertion.

### Alternative solutions

- **A failing response middleware**: rejected, because it runs before the head is sent (see above).
- **A harness seam in `send_response()`**, to fail inside `ResponseSender::send()`: rejected, because it is an image code change for a path with no failure point of its own.
- **A failing shutdown function or destructor**: rejected, because it runs after the guard's shutdown handler.
- **PHPUnit against `php -S` (cli-server)**: rejected, because it is not the production SAPI (mod_php), and the point of the issue is the real `header()` / `headers_sent()` behaviour.
- **One mechanism only**: `flush-` alone misses a middleware that takes the guard's buffer away, and `stream-` alone misses the documented `flush()` case and cannot cover `swallow` and `exit`. Both are kept, at the cost of 10 trigger requests per service.

### Backward compatibility

The change is harness-only: nothing under `source/` or `dockerfiles/` changes, so the production image and its behaviour are untouched. `check_image_is_clean` keeps proving that no harness code ships in it.

- **Trigger names**: the `flush-<kind>` and `stream-<kind>` names are new allowlist items, matched exactly like the existing ones, so they cannot shadow `exception` and the others. On a service that does not list them they stay proxied, so the existing refused-trigger check (`fatal` on `tent_harness_off`) is unaffected.
- **Existing triggers**: `exception`, `error`, `fatal`, `oom`, `swallow` and `exit`, and the assertions of #346, keep their behaviour. `fail(<kind>)` is reused unchanged.
- **Configuration**: `TENT_HARNESS_FAIL` in `docker-compose.yml` gains the new items on the services that run them.
- **Documentation**:
  - The trigger lists in `SmokeOutputMiddleware`'s docblock and in `docs/agents/dev-app.md` describe both families.
  - The header comment of `harness/run.sh` mentions the partial-response checks.
- **CI cost**: the harness run grows by ten requests per guarded service, each with its health check. `flush-fatal` and `stream-fatal` each wait about a second for their time limit, like `fatal`.

### Performance & security considerations

- **Crash switch, same gating as #346**: the new triggers are a crash switch that any client choosing the path can pull. They stay behind the `TENT_HARNESS_FAIL` allowlist: unset, empty or unlisted means the request is proxied. `SmokeOutputMiddleware` is only mounted into the harness containers, never into an image build context, and `check_image_is_clean` keeps proving that.
- **Unsupported on purpose**: `docs/creating-middlewares.md#output` lists calling `flush()` and writing straight to the output as unsupported. Its documented consequence, "if the headers were already sent, for example after `flush()`, the response is left as is and the failure is only logged", is what this issue verifies end to end. No operator doc change is needed.
- **No leak**:
  - `flush-` writes nothing past the guard.
  - `stream-` writes only a fixed, harmless partial text, and has no `swallow` or `exit` variant.
  - PHP's diagnostic for the failure stays out of the body because the guard forces `display_errors` off, and the harness asserts this.
- **Resource cost**: unchanged from #346. The `fatal` kinds burn about one second of CPU each, up to their lowered time limit. The `oom` kinds allocate about 8 MB above current usage, under a memory limit lowered for that request only. All of them are bounded by `FAILURE_MAX_TIME`. The harness runs on the private network of its own Compose project.

### Scope

In scope:

- The `flush-<kind>` triggers (six kinds) and `stream-<kind>` triggers (`exception`, `error`, `fatal`, `oom`) in `SmokeOutputMiddleware`.
- Allowing them in `TENT_HARNESS_FAIL` on the guarded services only: `tent_harness`, `tent_harness_log` and `tent_harness_dev_guard`.
- The `check_partial_failure` assertions described above, and the related documentation.

Out of scope:

- **The guard-off services** (`tent_harness_off`, `tent_harness_dev_off`) do not list the new triggers, so those paths are proxied there. With the guard off, the stray echo is sent before the trigger runs, so its status and headers can never be set. The run would only repeat PHP's raw behaviour, which #346 already covers.
- **A failure inside `ResponseSender::send()`**: see Alternative solutions.
- **Reporting the early buffer close on the failure path**: tracked in #352.
- **The triggers and assertions of #346 itself.**

## Benefits

- Covers the last untested branch of `OutputGuard::answerFailure()` end to end, against the real `header()` / `headers_sent()` behaviour that PHPUnit under the CLI cannot reproduce.
- Verifies, against the shipped image, the documented contract in `docs/creating-middlewares.md` ("if the headers were already sent, for example after `flush()`, the response is left as is and the failure is only logged").
- Proves that even a middleware which unwinds the guard's buffer and streams cannot make a failure leak diagnostics or the marker into the response.
