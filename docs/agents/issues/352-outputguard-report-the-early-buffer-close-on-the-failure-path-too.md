# Issue: OutputGuard: report the early buffer close on the failure path too

## Description

`OutputGuard::closeBuffers()` logs, in mode `log`, `OutputGuard buffer was closed before the response was sent; stray output may have reached the client` when it finds its buffer already gone. On the failure path (`handleShutdown()` → `abandonBuffers()`), it is called as `closeBuffers(false)`, which suppresses that warning, because PHP wipes every buffer itself after an out of memory error.

## Problem

When a middleware unwinds the guard's buffer (for instance to stream a response) and the request then fails, nothing tells the operator that the guard's buffer was taken away: the only hint is the guard's `headers already sent, response left as is` error line. The suppression is only needed after an out of memory error, but it applies to every failure. The guard currently cannot tell "PHP wiped my buffer" from "someone else unwound it", because it only looks at the buffer level afterwards.

## Expected Behavior

In mode `log`, whenever the guard's buffer was unwound by someone else before the response was sent, the `OutputGuard buffer was closed before the response was sent; stray output may have reached the client` warning is logged — on the success path as today, and now on the failure path too, whatever the failure (fatal error, out of memory error after the unwind, swallowed exception, `exit`). When PHP itself wiped the buffers (out of memory with the buffer still in place) or the buffer is still in place, no warning is logged. The response itself is unchanged.

## Solution

Let the guard observe the unwind itself, instead of inferring it.

- When anyone ends a buffer (`ob_end_clean()`, `ob_end_flush()`, `ob_get_clean()`, …), PHP calls that buffer's handler with `PHP_OUTPUT_HANDLER_FINAL` set. `capture()` sets a flag (e.g. `$this->unwoundExternally = true`) when it sees `FINAL` while `$this->closed` is still false — i.e. the guard is not the one closing it. Setting a bool is allowed inside an output handler (no output, no allocation).
- `closeBuffers()` reports the early close when the buffer is gone **and** the flag is set, on both the success and the failure path. The `$reportEarlyClose` parameter goes away: a buffer gone without the flag set was wiped by PHP itself (out of memory), and is not reported.
- This covers `stream-oom` too (the middleware unwound the buffer before the error), needs no error message parsing, and cannot be spoofed by userland errors.

### Spike first

C relies on PHP **not** calling the guard's handler when it wipes the buffers after an out of memory error. The #350 harness supports it — on `flush-oom` the guard counts none of the 16 stray bytes, so its handler never received the content — but does not prove the handler is not called at all. Implement the flag, then run `flush-oom` on `tent_harness_log`: it must still produce no early-close warning.

### Fallback (if the spike fails)

If PHP does call the handler with `FINAL` when wiping the buffers, fall back to detecting out of memory from the error: `handleShutdown()` resolves the fatal error first and passes it to `abandonBuffers()`, which calls `closeBuffers(!$this->isOutOfMemory($fatalError))`. `isOutOfMemory()` holds when the type is exactly `E_ERROR` and the message starts with `Allowed memory size of` or `Out of memory`. In that case, `stream-oom` keeps no warning (accepted false negative), and the fallback edge cases below apply. Record in the PR which approach was taken and why.

### Scope

**In scope**

- `OutputGuard`: the `capture()` flag, the reporting rule in `closeBuffers()`, removal of the `$reportEarlyClose` parameter, and updated docblocks (`capture()`, `closeBuffers()`, `abandonBuffers()`).
- Every failure where the guard's buffer was unwound by someone else reports the early close, including failures without a fatal error (swallowed exception, `exit`).
- PHPUnit coverage in `OutputGuardTest`.
- End-to-end harness, `tent_harness_log` only: flip the #350 check so it expects the early-close warning for every `stream-*` trigger (`stream-exception`, `stream-error`, `stream-fatal`, `stream-oom`), and expects it absent for every `flush-*` trigger, `flush-oom` included (their buffer is still in place, or wiped by PHP — a warning there is a false positive). With the fallback, `stream-oom` expects it absent.
- Documentation updates (see Backward compatibility).

**Out of scope**

- Buffer level heuristics (comparing `ob_get_level()` with 0 or `baseLevel`): `baseLevel` is normally 0, so they cannot tell the two cases apart.
- Modes `discard` and `off`, which never log it.
- The wording or level (`WARN`) of the early-close message.
- New `stream-exit` / `stream-swallow` harness triggers: the no-fatal-error case is covered by PHPUnit only.

### Edge cases

- **The guard closing its own buffer**: `$this->closed` is set before `closeBuffers()` runs `ob_end_clean()`, so the `FINAL` call it causes does not set the flag. Unwinding buffers opened above the guard's (`ob_end_flush()` loop) does not invoke the guard's handler with `FINAL`.
- **`ob_clean()` / `ob_flush()` by someone else**: the handler is called without `FINAL` and the buffer stays in place, so no flag and no warning — correct, the guard still holds its buffer.
- **Timeouts and stack overflow** (`Maximum execution time…`, `Maximum call stack size…`): no special case; the flag alone decides.
- **Memory after an out of memory error**: the flag is set before the error in the `stream-oom` case, and reading it allocates nothing.
- **Buffer unwound by something else** (a shutdown function registered before the guard's, or a middleware unwinding below `baseLevel`, taking a pre-existing `output_buffering` buffer with it): the handler sees `FINAL`, so the guard warns — correct, it did lose its buffer.
- **Log order**: on the failure path the early-close `WARN` line comes before the `ERROR` failure line, since `abandonBuffers()` runs before `answerFailure()`. Document it; the harness does not assert the order.
- **Fallback only**:
  - Both out of memory messages — `Allowed memory size of N bytes exhausted…` (memory limit) and `Out of memory (allocated N)…` (system allocation failed) — suppress the warning; the harness can only trigger the first, PHPUnit covers both.
  - The type must be exactly `E_ERROR`, so that `trigger_error('Allowed memory size of…', E_USER_ERROR)` is not taken for an out of memory error.
  - The check runs after the reserve is released and uses a plain `str_starts_with()`, allocating nothing.

### Testing strategy

- PHPUnit (`OutputGuardTest`), mode `log`:
  - buffer unwound externally, then success → warning (unchanged behaviour);
  - buffer unwound externally, then failure with a fatal error, with an out of memory error, and without a fatal error (`exit`/swallow) → warning;
  - buffer still in place on failure → no warning;
  - buffer gone without the handler having seen `FINAL` (simulated PHP wipe) → no warning;
  - `ob_clean()` by someone else → no flag, no warning;
  - modes `discard`/`off` → never logged.
  - With the fallback: both out of memory messages, an `E_USER_ERROR` with the same prefix, and other `E_ERROR`s.
- Harness: the flipped `tent_harness_log` checks described in Scope, plus the `flush-oom` spike.

### Backward compatibility

- The response (status, headers, body) is unchanged: the guard only logs more.
- Modes `discard` and `off` are unchanged.
- No public API or configuration change: `handleShutdown()` and `capture()` keep their signatures; only private helpers change.
- Mode `log` writes one more `WARN` line on failures where the guard's buffer was unwound by someone else. Such requests already log an `ERROR` line; `LOG_LEVEL=error` still removes the new one.
- Documentation to update:
  - `docs/guides/tent/reference.md` (stray output section): the closed-buffer warning is written "when the request then completes" — it is now also written when the request fails.
  - `docs/agents/dev-app.md` (harness table, `tent_harness_log` row): "For `stream-`, no `buffer was closed before the response was sent` warning" becomes: present for every `stream-` trigger, absent for every `flush-` trigger.

### Performance & security

- Performance: a bitmask test in `capture()` and a bool check at close — negligible.
- Security: an improvement. A buffer unwound before a failure means stray output may have reached the client; today that goes unreported. The new line is fixed text with no request data or excerpt, so it leaks nothing. No message parsing, so nothing to spoof (the fallback requires exactly `E_ERROR`). No new attack surface.

## Benefits

- Operators learn that stray output may have reached the client on failed requests too, instead of only seeing `headers already sent, response left as is`.
- The guard observes the unwind instead of inferring it, so the out of memory exemption needs no error message parsing and `stream-oom` is reported.

Arcanum version: 2.4.0
