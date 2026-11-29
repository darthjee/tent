# Infra Plan: End-to-end harness: assert request failures become a clean 500 through the output guard

Main plan: [plan.md](plan.md)

## Shared contracts

Add `TENT_HARNESS_FAIL` to the `environment:` of each harness Tent service, with exactly these values:

| Service | `TENT_HARNESS_FAIL` |
|---|---|
| `tent_harness` | `"exception,error,fatal,oom,swallow,exit"` |
| `tent_harness_log` | `"exception,error,fatal,oom,swallow,exit"` |
| `tent_harness_dev_guard` | `"exception,error,fatal,oom,swallow,exit"` |
| `tent_harness_dev_off` | `"exception,error,fatal,oom,swallow,exit"` |
| `tent_harness_off` | `"exception"` |

`TENT_HARNESS_EMIT: "warning,echo"` stays on every service, unchanged.

## Implementation Steps

### Step 1 — Add `TENT_HARNESS_FAIL` to the harness services

In `docker-compose.yml`, add the `TENT_HARNESS_FAIL` line right after `TENT_HARNESS_EMIT` in each of the five services above, quoted the same way.

Change nothing else:
- no new service and no `links:` change in `harness_client`;
- no port, `container_name` or `env_file`;
- anchors, image tags and volumes stay as they are.

`tent_harness_off` deliberately allows only `exception`: it is where the harness proves that a trigger which is not listed is refused.

## Files to Change

- `docker-compose.yml` — one `TENT_HARNESS_FAIL` line per harness Tent service (`profiles: [harness]`).

## CI Checks

- `docker compose --profile harness config --quiet` (syntax), then `make harness ARCH=<host arch>` once the harness side has landed.

## Notes

- Before the harness changes land, the new variable has no effect: the middleware ignores it, so this change is safe to commit first.
