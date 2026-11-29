# Harness Plan: End-to-end harness: assert request failures become a clean 500 through the output guard

Main plan: [plan.md](plan.md)

## Shared contracts

What you can rely on `infra` providing in `docker-compose.yml`:

| Service | `TENT_HARNESS_FAIL` |
|---|---|
| `tent_harness` | `"exception,error,fatal,oom,swallow,exit"` |
| `tent_harness_log` | `"exception,error,fatal,oom,swallow,exit"` |
| `tent_harness_dev_guard` | `"exception,error,fatal,oom,swallow,exit"` |
| `tent_harness_dev_off` | `"exception,error,fatal,oom,swallow,exit"` |
| `tent_harness_off` | `"exception"` |

What you implement:

- `TENT_HARNESS_FAIL` is a comma-separated allowlist, items trimmed. Unset or empty means none, and unknown items are ignored.
- `GET /__harness/fail/<trigger>` fires `<trigger>` only when it is allowed. Otherwise the middleware does nothing and the request is proxied to httpbin, which answers `404`.
- `TENT_HARNESS_EMIT` is unchanged, and its output is emitted before the failure.

No new service, no `links:` change. If you need anything else from `docker-compose.yml`, report it instead of editing it.

## Steps

- [01 — Failure triggers in SmokeOutputMiddleware](harness/01-failure-triggers.md)
- [02 — Image checks and fixture in run.sh](harness/02-image-checks-and-fixture.md)
- [03 — Failure path assertions in run.sh](harness/03-failure-path-assertions.md)
- [04 — Same-connection follow-up and gating check](harness/04-follow-up-and-gating.md)
- [05 — Mutation verification](harness/05-mutation-verification.md)

## CI Checks

- `make harness ARCH=<host arch>` or `.claude/scripts/check_harness.sh` (CI: "End-to-end harness" step of `verify`, `make ci-harness ARCH=amd64`).
- `shellcheck harness/run.sh`, when available.
- `composer lint` in `tent_tests` for `harness/configuration/*.php` (PSR-12).

## Notes

- Follow the existing conventions:
  - every wait is a bounded poll, reusing `LOG_TIMEOUT` and `expect_new_stderr_line`;
  - `pass` / `fail` are the only reporting primitives;
  - every request goes through `harness_client`;
  - no fixed sleeps.
- `REQUEST_PATHS`, its reference fetch and `check_service` stay untouched. The six existing checks must keep passing unchanged, including `no OutputGuard line on stderr` on `tent_harness` for the normal paths.
- If a trigger exposes a real guard bug, do not touch `source/`. Report it, so a blocking fix issue can be opened.
- Commits: implementation and its assertions together, in atomic commits. Docs (`docs/agents/dev-app.md`) are done by the architect in a separate commit.
