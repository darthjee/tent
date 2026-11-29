# Tent Plan: OutputGuard: report the early buffer close on the failure path too

Main plan: [plan.md](plan.md)

## Shared contracts

Produce the early-close behaviour of the table in [plan.md](plan.md#shared-contracts): same message, same `warn` level, mode `log` only, written before the failure `error` line. `handleShutdown()` and `capture()` keep their public signatures. If the harness spike reports the early-close line on `flush-oom`, switch to the fallback described in plan.md.

## Implementation Steps

### Step 1 — Detect the external unwind in `capture()` and report on every path

In `source/source/lib/service/OutputGuard.php`:

- Add `private bool $unwoundExternally = false;` with a docblock ("Whether the guard's buffer was ended by someone else").
- In `capture()`, set it when `($phase & PHP_OUTPUT_HANDLER_FINAL) !== 0 && !$this->closed`. Keep the method free of output, `ob_*` calls and logging, and allocation-free for this branch (a bool assignment). Update its docblock.
- `discard()` and `abandonBuffers()` already set `$this->closed = true` before `closeBuffers()`, so the guard's own `ob_end_clean()` never sets the flag; keep that ordering and say so in a comment. The `ob_end_flush()` loop on buffers above the guard's flushes into the guard's buffer without `FINAL` for it.
- `closeBuffers()`: when `ob_get_level() <= $this->baseLevel`, report the early close only if `$this->unwoundExternally`, on both paths. Keep the rest of today's line order, which the current tests encode:
  - success path (`discard()`): early-close line only, then return — `reportDiscarded()` is not called (unchanged);
  - failure path (`abandonBuffers()`): early-close line (new, when the flag is set), then `reportDiscarded()` as today — `testStrayOutputOfAWipedBufferIsStillReported` and the harness `stream-*` discard warning rely on it.
  The `$reportEarlyClose` parameter no longer fits that meaning; replace it with one that says which path is closing (e.g. `bool $failing`), or split the method — the tent agent's choice, as long as the order above holds.
- `abandonBuffers()` updates its call accordingly. Update the `closeBuffers()` / `abandonBuffers()` docblocks: a buffer gone without the flag was wiped by PHP itself (out of memory) and is not reported.
- Fallback (only if the spike fails): instead of the flag, `handleShutdown()` resolves `$fatalError` before `abandonBuffers($fatalError)`, which reports the early close unless `$this->isOutOfMemory($fatalError)`; `isOutOfMemory()` is true when `$error['type'] === E_ERROR` and the message `str_starts_with()` `Allowed memory size of` or `Out of memory`. No allocation in that check; comment it.

### Step 2 — PHPUnit coverage

In `source/tests/unit/lib/service/OutputGuardTest.php` (mode `log` unless stated):

- `ob_end_clean()` / `ob_end_flush()` of the guard's buffer, then `discard()` → early-close line (existing test, unchanged).
- Same external unwind, then `handleShutdown()` with an `E_ERROR`, with an out of memory `E_ERROR` (`Allowed memory size of …`), and with `null` (`exit`/swallow) → early-close `warn` line, then the discarded-bytes lines when there was stray output, then the failure `error` line (and the `debug` message line when fatal).
- `testBufferWipedBeforeShutdownIsNotReportedAsClosedEarly` currently simulates a PHP wipe with `ob_end_clean()`, which now sets the flag. Rework it: simulate the wipe so the handler never sees `FINAL` (e.g. reset `unwoundExternally` through reflection after `ob_end_clean()`, or drive `capture()` directly), and keep asserting no early-close line. Rename the unwind variant accordingly.
- Buffer still in place on failure → no early-close line.
- `capture('', PHP_OUTPUT_HANDLER_CLEAN)` / `ob_clean()` by someone else → no flag, no line.
- `capture(..., PHP_OUTPUT_HANDLER_FINAL)` while the guard closes its own buffer → no flag.
- Modes `discard` and `off` → never logged.
- Fallback only: both out of memory messages suppress it; an `E_USER_ERROR` with the `Allowed memory size of` prefix and a non out of memory `E_ERROR` (`Maximum execution time …`) do not.

## Files to Change

- `source/source/lib/service/OutputGuard.php` — the flag, `capture()`, `closeBuffers()`, `abandonBuffers()`, docblocks.
- `source/tests/unit/lib/service/OutputGuardTest.php` — the cases above.

## CI Checks

- `source/`: `docker compose run --rm tent_tests composer tests` and `docker compose run --rm tent_tests composer lint` (CI jobs running `composer lint` / PHPUnit in `.circleci/config.yml`).

## Notes

- Commit as `feat(tent): …` / `test(tent): …` referencing issue #352.
- The spike result decides between C and the fallback; do not ship both.
