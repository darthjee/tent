# Plan: OutputGuard: report the early buffer close on the failure path too

Issue: [352-outputguard-report-the-early-buffer-close-on-the-failure-path-too.md](../../issues/352-outputguard-report-the-early-buffer-close-on-the-failure-path-too.md)

## Overview

`OutputGuard` stops inferring "my buffer was taken away" from the buffer level alone. `capture()` records when its buffer is ended by someone else (it receives `PHP_OUTPUT_HANDLER_FINAL` while the guard is not closing it), and `closeBuffers()` reports the early close whenever the buffer is gone **and** that flag is set, on the success and the failure path alike. A buffer wiped by PHP itself after an out of memory error never reaches the handler, so it stays silent. The end-to-end harness check added by #350 is flipped, and the reference guide is updated. A `flush-oom` spike validates the approach first; if it fails, the guard falls back to detecting out of memory from `error_get_last()`.

## Agents involved

- [tent](tent.md)
- [harness](harness.md)
- [product-dev-extending](product-dev-extending.md)

## Shared contracts

Log line (unchanged text and level), written in mode `log` only:

```text
[WARN] OutputGuard buffer was closed before the response was sent; stray output may have reached the client
```

When it is written (approach C, primary):

| Situation | Early-close line |
|-----------|------------------|
| Guard's buffer ended by someone else (`ob_end_clean()`, `ob_end_flush()`, `ob_get_clean()`, …), then success | yes (unchanged) |
| Guard's buffer ended by someone else, then any failure: fatal error, out of memory, swallowed `Throwable`, `exit()` | **yes (new)** |
| Guard's buffer still in place at shutdown | no |
| Guard's buffer wiped by PHP itself (out of memory, handler never called with `FINAL`) | no |
| `ob_clean()` / `ob_flush()` by someone else (buffer stays) | no |
| Modes `discard` / `off` | never |

On the failure path the line comes before the `[ERROR] OutputGuard …` failure line. Response status, headers and body are unchanged.

Harness expectations on `tent_harness_log` (approach C):

- `stream-exception`, `stream-error`, `stream-fatal`, `stream-oom`: one new early-close line.
- every `flush-*` trigger, `flush-oom` included: no early-close line.

**Spike / fallback hand-off.** `tent` implements C first; `harness` runs `make harness` (it builds the local verify image). If `flush-oom` on `tent_harness_log` logs the early-close line, C is invalid: `tent` switches to the fallback (out of memory = type exactly `E_ERROR` and message starting with `Allowed memory size of` or `Out of memory`; any other failure with the buffer gone reports), and `harness` expects the line absent for `stream-oom` too. The PR description records which approach shipped and why.

## Notes

- Architect scope, done alongside the documentation commit:
  - `docs/agents/architecture.md` (`OutputGuard` mode table, `log` row, ~line 82): "a `warn` line if user code closed the guard's buffer before a successful response" — drop "successful"; mention the `FINAL`-flag detection and that a buffer wiped by PHP after out of memory is not reported.
  - `docs/agents/dev-app.md` (harness table, `tent_harness_log` row, ~line 241): "For `stream-`, no `buffer was closed before the response was sent` warning" becomes: present for every `stream-` trigger, absent for every `flush-` trigger (adjust for `stream-oom` if the fallback ships).
- One behavioral change per PR: code + tests first, harness next, documentation in separate commits (contributing rules).
