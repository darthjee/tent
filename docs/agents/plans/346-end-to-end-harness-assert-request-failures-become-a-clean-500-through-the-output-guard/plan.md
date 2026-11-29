# Plan: End-to-end harness: assert request failures become a clean 500 through the output guard

Issue: [346-end-to-end-harness-assert-request-failures-become-a-clean-500-through-the-output-guard.md](../../issues/346-end-to-end-harness-assert-request-failures-become-a-clean-500-through-the-output-guard.md)

## Overview

This plan extends the end-to-end harness so that the 500 path of `#340` runs against the real production and dev images. It changes no production file.

- `SmokeOutputMiddleware` gains six failure triggers (`exception`, `error`, `fatal`, `oom`, `swallow`, `exit`). A request selects one with `GET /__harness/fail/<trigger>`, and the trigger fires only if it is listed in the service's `TENT_HARNESS_FAIL` allowlist.
- `harness/run.sh` gains:
  - a `FAILURE_PATHS` loop asserting the clean 500 on the guard services and containment on the controls;
  - a follow-up `/json` request on the same keep-alive connection;
  - a gating check;
  - an image-cleanliness check.
- `docker-compose.yml` only gains one `TENT_HARNESS_FAIL` entry per harness service.

## Agents involved

- [harness](harness.md)
- [infra](infra.md)

The documentation in `docs/agents/dev-app.md` belongs to the `architect`; see "Architect follow-up" below.

## Shared contracts

### Environment variable `TENT_HARNESS_FAIL`

- A comma-separated allowlist of failure triggers, items trimmed. Unset or empty means none, and unknown items are ignored.
- Valid items: `exception`, `error`, `fatal`, `oom`, `swallow`, `exit`.
- `TENT_HARNESS_EMIT` is unchanged and keeps `"warning,echo"` on every service.

Values per service, written by `infra` and read by `harness`:

| Service | `TENT_HARNESS_FAIL` |
|---|---|
| `tent_harness` | `"exception,error,fatal,oom,swallow,exit"` |
| `tent_harness_log` | `"exception,error,fatal,oom,swallow,exit"` |
| `tent_harness_dev_guard` | `"exception,error,fatal,oom,swallow,exit"` |
| `tent_harness_dev_off` | `"exception,error,fatal,oom,swallow,exit"` |
| `tent_harness_off` | `"exception"` (target of the gating check: `/__harness/fail/fatal` must be proxied as httpbin's `404`) |

### Rest of the contract

- **Path:** `GET /__harness/fail/<trigger>`. `<trigger>` is the last path segment, matched exactly, and any query string is ignored. A path that is not allowed is proxied unchanged.
- **Unchanged:** no new service, no `links:` change, no port, no `container_name`. The `x-harness-prod` / `x-harness-dev` anchors and the volume mounts stay as they are.

## Architect follow-up

`docs/agents/dev-app.md`, under "End-to-end harness (production image)":

- The service matrix gains a `TENT_HARNESS_FAIL` column and the failure rows.
- "Reading a failure" gains the `/__harness/fail/<trigger>` paths, plus the `image no harness code`, `connection not reused` and gating-check failures.
- The mutation table gains:
  - one row per trigger with `TENT_HARNESS_FAIL: ""`;
  - forcing `TENT_OUTPUT_GUARD: "off"` on a guard service;
  - an `OutputGuard` / `ServerErrorResponder` variant that prints the marker into the body;
  - an image containing `SmokeOutputMiddleware.php`.

Docs go in a separate commit, after the harness and infra changes.

## CI Checks

- `harness/` + `docker-compose.yml`: `make harness ARCH=<host arch>`, or `.claude/scripts/check_harness.sh` (CI: the "End-to-end harness" step of `verify` in `.circleci/config.yml`, `make ci-harness ARCH=amd64`).
- `shellcheck harness/run.sh`, when available.
- `composer lint` in `tent_tests` for the PHP in `harness/configuration/` (PSR-12).

## Notes

- **If the harness exposes a real guard bug,** do not fix `source/` here. Spin off a fix issue that blocks this one, and add no xfail or skip mechanism.
- **Out of scope:** failures after the headers are sent, tracked in [#350](https://github.com/darthjee/tent/issues/350).
