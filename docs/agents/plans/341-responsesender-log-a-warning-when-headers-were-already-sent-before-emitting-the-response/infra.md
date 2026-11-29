# Infra Plan: ResponseSender: log a warning when headers were already sent before emitting the response

Main plan: [plan.md](plan.md)

## Shared contracts

`tent_harness_off` must run with `LOG_LEVEL: warn` so the `ResponseSender headers already sent …` warn line reaches stderr. All other harness services keep their current environment.

## Implementation Steps

### Step 1 — Raise tent_harness_off log level
In `docker-compose.yml`, change `tent_harness_off`'s `LOG_LEVEL: error` to `LOG_LEVEL: warn`.

## Files to Change
- `docker-compose.yml` — `tent_harness_off.environment.LOG_LEVEL` → `warn`.

## Notes
- Only affects the harness profile; no image or dev-service change.
