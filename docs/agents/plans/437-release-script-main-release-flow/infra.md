# Infra Plan: Release script: main release flow

Issue: [437-release-script-main-release-flow.md](../../issues/437-release-script-main-release-flow.md)

## Overview
All the work is under `scripts/`. The issue's `## Solution` section holds the decisions that fill the gaps in the spec.

## Context
`scripts/release/` already has `checks.sh`, `ci_wait.sh`, `main_ci.sh` and `pr.sh` (only the PR wait). The `scripts_tests` Compose service, the `scripts_test` CI job and the reworked `bump_version.sh` are in place. Resume, the start-up order and the runbook are out of scope.

Spec: [Release script](docs/agents/specs/release-script/specs.md)
Spec revision: `sha256:df0b64a3b744865beb25c4b5169f56234f45dd84b1ccf9fc55517242f5ef4674`
The spec wins on technical detail; the issue on scope.

## Steps

- [01 — Arguments, preflight and versions](infra/01-arguments-preflight-versions.md)
- [02 — Branch, bump and summary](infra/02-branch-bump-summary.md)
- [03 — PR, merge, tag and cleanup](infra/03-pr-merge-tag-cleanup.md)
- [04 — Release scenarios](infra/04-release-scenarios.md)

## CI Checks
- `scripts/`: `docker compose run --rm scripts_tests` (CI job: `scripts_test`)

## Notes
- The script must run on macOS `bash` 3.2 and BSD tools, while the tests run on Linux. Avoid `${var,,}`, associative arrays, `mapfile`, empty-array expansion under `set -u` and `sort -V`.
- `set -e` is off inside a function called from a condition, so handle every error explicitly, as the existing parts do.
- Each part starts with a header naming the globals and functions it uses; split a file past 150 to 200 lines.
- Never run `release.sh` against the real repository, with or without `--dry-run`.
