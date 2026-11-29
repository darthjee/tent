# Harness Plan: OutputGuard: report the early buffer close on the failure path too

Main plan: [plan.md](plan.md)

## Shared contracts

Rely on `tent` producing the early-close line per [plan.md](plan.md#shared-contracts). Expectations on `tent_harness_log`: one new early-close line for every `stream-*` trigger, none for any `flush-*` trigger (with the fallback: none for `stream-oom` either).

## Implementation Steps

### Step 1 — Flip the #350 check and run the spike

In `harness/run.sh`, in the `tent_harness_log` branch of the partial-trigger checks (~line 912):

- Replace `expect_no_new_stderr_line "no early-close warning on the failure path (#352)" "$GUARD_EARLY_CLOSE_TEXT"` for `family == stream` with `expect_new_stderr_line "$GUARD_EARLY_CLOSE_TEXT"` (named e.g. "early-close warning on the failure path"), and update the comment: the middleware ended the guard's buffer with `ob_end_flush()`, so the guard reports it.
- For `family == flush` (every `flush-*`, `flush-oom` included), add `expect_no_new_stderr_line "no early-close warning while the guard's buffer is in place" "$GUARD_EARLY_CLOSE_TEXT"`; for `flush-oom` the reason is that PHP wiped the buffer itself.
- Keep these checks before the discard warning, as today, so a regression is named by them.
- Run `make harness` (builds the local verify image; pass `ARCH=arm64` on Apple silicon) once `tent` has landed Step 1. **Spike:** if `flush-oom` on `tent_harness_log` logs the early-close line, report it to `tent` (fallback) and expect the line absent for `stream-oom`.
- Update the header comment of `run.sh` (~line 18) if it describes the early-close expectation.

## Files to Change

- `harness/run.sh` — the flipped and added checks, comments.

## CI Checks

- `harness/`: `make harness` locally (CI: "End-to-end harness" step of `verify`, `make ci-harness`).

## Notes

- `docs/agents/dev-app.md` describes these expectations; it is architect scope (see plan.md Notes) — report the final expectations instead of editing it.
