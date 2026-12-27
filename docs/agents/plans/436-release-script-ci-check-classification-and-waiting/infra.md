# Infra Plan: Release script: CI check classification and waiting

Main plan: [plan.md](plan.md)

## Overview
Add `checks.sh`, the shared poll loop, the PR and `main` waits and their tests, all under `scripts/`.

## Context
`main` requires no status check, so the release script must check CI itself. `release.sh` does not exist yet: it comes in #437, which calls these functions. The issue's "Decisions" section fixes what the spec leaves open.

Spec: [Release script](docs/agents/specs/release-script/specs.md)
Spec revision: `sha256:df0b64a3b744865beb25c4b5169f56234f45dd84b1ccf9fc55517242f5ef4674`
The spec wins on technical detail; the issue on scope.

## Steps

- [01 — Check classification](infra/01-check-classification.md)
- [02 — Queries and poll loop](infra/02-queries-and-poll-loop.md)
- [03 — PR and main waits](infra/03-pr-and-main-waits.md)
- [04 — Stubs and wait scenarios](infra/04-stubs-and-wait-scenarios.md)

## CI Checks
- `scripts`: `docker compose run --rm scripts_tests` (CI job: `scripts_test`)

## Notes
- Code must run on `bash` 3.2: no associative arrays, `mapfile` or `${var,,}`. Tests run on `bash` 5, so this is checked by review.
- Each part has a header naming the globals and functions it uses, and stays under about 150 to 200 lines.
- The stubs return filtered lines, so the `-q` expressions are not tested. Check each one by hand with read-only `gh` calls against an existing PR and commit (for example PR #432 and `4445951`).
- `release.sh`, opening the PR, merging, tagging and documentation are out of scope.
