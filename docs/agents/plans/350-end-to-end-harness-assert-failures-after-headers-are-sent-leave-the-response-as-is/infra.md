# Infra Plan: End-to-end harness: assert failures after headers are sent leave the response as is

Main plan: [plan.md](plan.md)

## Shared contracts

`TENT_HARNESS_FAIL` on `tent_harness`, `tent_harness_log` and `tent_harness_dev_guard` becomes exactly:

```
exception,error,fatal,oom,swallow,exit,flush-exception,flush-error,flush-fatal,flush-oom,flush-swallow,flush-exit,stream-exception,stream-error,stream-fatal,stream-oom
```

`tent_harness_off` and `tent_harness_dev_off` keep their current value.

## Implementation Steps

### Step 1 — Allow the partial-response triggers on the guarded harness services

In `docker-compose.yml`, append the ten `flush-*` and `stream-*` items to `TENT_HARNESS_FAIL` on `tent_harness`, `tent_harness_log` and `tent_harness_dev_guard`, giving the exact value above. Leave every other key of those services, and the two guard-off services, untouched. No other harness service property changes: no ports, no `container_name`, no `env_file`.

If the harness reports that the `flush-` family was dropped (see plan.md Notes), list only the four `stream-*` items instead.

## Files to Change

- `docker-compose.yml`: `TENT_HARNESS_FAIL` on the three guarded harness services.

## CI Checks

- `docker compose --profile harness config >/dev/null` validates the file locally.
- `make ci-harness ARCH=<arch>` (CI: the "End-to-end harness" step of the `verify` job) exercises it together with the harness changes.

## Notes

- The value is long but kept on one line, the same comma-separated format the middleware parses.
