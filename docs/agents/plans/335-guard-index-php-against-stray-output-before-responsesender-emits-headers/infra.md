# Infra Plan: Guard index.php against stray output before ResponseSender emits headers

Main plan: [plan.md](plan.md)

## Shared contracts

- The dev app container runs with `TENT_OUTPUT_GUARD=off`, so PHP warnings stay visible in responses during development. The production image (`dockerfiles/tent`) sets nothing: the code default `discard` applies.

## Implementation Steps

### Step 1 — Dev stack keeps warnings visible

In `docker-compose.yml`, add `- TENT_OUTPUT_GUARD=off` to the `environment` list of `tent_app`, next to `PHP_ENV=development`. Use the compose service, not `ENV` in `dockerfiles/dev_tent/Dockerfile`, so a developer can override it per run (`TENT_OUTPUT_GUARD=discard`) for the manual verification described in the issue. `tent_tests` needs no change (PHPUnit never runs `index.php`), and no CI image changes.

Apache under `apache2-foreground` inherits the container environment, so `getenv()` sees the value the same way it sees `LOG_LEVEL`.

## Files to Change

- `docker-compose.yml` — `TENT_OUTPUT_GUARD=off` for `tent_app`.

## Notes

- `dockerfiles/tent` (production) and `dockerfiles/tent-test` stay untouched.
