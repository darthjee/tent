# Harness Plan: ResponseSender: log a warning when headers were already sent before emitting the response

Main plan: [plan.md](plan.md)

## Shared contracts

Relies on:
- `tent` emitting `[WARN] ResponseSender headers already sent (output started at <file>:<line>); status <code> and <n> headers dropped`;
- `infra` setting `tent_harness_off`'s `LOG_LEVEL` to `warn`.

## Implementation Steps

### Step 1 — Assert the warning on the guard-off service
In `harness/run.sh`, add a constant (e.g. `SENDER_WARN_TEXT='ResponseSender headers already sent (output started at '`) and, in `check_service`'s `tent_harness_off` branch, call `expect_new_stderr_line "$SENDER_WARN_TEXT"`. Also assert the line names the middleware: the new stderr line(s) matching `SENDER_WARN_TEXT` contain `SmokeOutputMiddleware.php:` (avoid hard-coding the line number or container path).

### Step 2 — Assert absence on guarded services
In the `tent_harness` and `tent_harness_log` branches, assert no new stderr line contains `SENDER_WARN_TEXT` (same pattern as the existing "no OutputGuard line on stderr" check). Note `tent_harness` runs at `LOG_LEVEL=error`, so the meaningful negative check is `tent_harness_log` (debug); keep both for symmetry. Dev services are skipped (their stderr is no contract).

## Files to Change
- `harness/run.sh` — new constant and assertions in `check_service`.

## CI Checks
- `harness/`: `make harness ARCH=<host arch>` (CI: "End-to-end harness" step of `verify`, `make ci-harness`).

## Notes
- If `tent_harness_off`'s `LOG_LEVEL` is not yet `warn`, the positive assertion fails by timeout — coordinate with `infra`.
- Update the run.sh header/section comments describing what the off service proves.
