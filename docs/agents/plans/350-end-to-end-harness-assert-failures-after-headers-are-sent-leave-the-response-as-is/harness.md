# Harness Plan: End-to-end harness: assert failures after headers are sent leave the response as is

Main plan: [plan.md](plan.md)

## Shared contracts

What this agent relies on, and what it must produce:

- **Relies on infra**: `TENT_HARNESS_FAIL` on `tent_harness`, `tent_harness_log` and `tent_harness_dev_guard` lists the ten new items, `flush-exception`, `flush-error`, `flush-fatal`, `flush-oom`, `flush-swallow`, `flush-exit`, `stream-exception`, `stream-error`, `stream-fatal` and `stream-oom`, on top of the six existing ones. The guard-off services list none of them.
- **Produces**: the triggers send status `203`, `Content-Type: text/plain` and `X-Tent-Harness-Partial: flush|stream`. The `stream-` family then writes exactly `SmokeOutputMiddleware::PARTIAL_BODY` = `tent harness partial body\n`, and the `flush-` family writes no body.

## Steps

- [01 — Add the flush- and stream- triggers to SmokeOutputMiddleware](harness/01-add-partial-triggers.md)
- [02 — Add the constants and helpers for partial failures to run.sh](harness/02-add-run-constants-and-helpers.md)
- [03 — Add check_partial_failure and run it on the guarded services](harness/03-add-check-partial-failure.md)
- [04 — Run the harness and the mutation checks](harness/04-verify-and-mutation-checks.md)

## CI Checks

- `harness/`: `.claude/scripts/check_harness.sh` or `make harness ARCH=<host arch>` (CI: the "End-to-end harness" step of `verify`, `make ci-harness ARCH=amd64`).
- `shellcheck harness/run.sh`, when available.
- `php -l harness/configuration/SmokeOutputMiddleware.php`.

## Notes

- Do not touch `source/`, `dockerfiles/`, `docs/` or `docker-compose.yml`. Report the needed doc rows (step 04) to the architect.
- `SmokeOutputMiddleware` must never move into an image build context. `check_image_is_clean` must keep passing.
- The existing #346 triggers and assertions must keep their behaviour unchanged.
