# Plan: Release script: resume, start-up order and runbook

Issue: [438-release-script-resume-start-up-order-and-runbook.md](../../issues/438-release-script-resume-start-up-order-and-runbook.md)

## Overview
Make a second run of `scripts/release.sh` recognise what an earlier run left (`scripts/release/resume.sh`, with stubbed scenarios), then document releasing in a runbook.

Spec: [Release script](docs/agents/specs/release-script/specs.md)
Spec revision: `sha256:df0b64a3b744865beb25c4b5169f56234f45dd84b1ccf9fc55517242f5ef4674`
The spec wins on technical detail; the issue on scope.

## Agents involved

- [infra](infra.md)
- [architect](architect.md)

## Shared contracts

`infra` produces the behaviour that `architect` documents:

- Command line is unchanged: `scripts/release.sh <X.Y.Z|major|minor|patch> [--yes] [--dry-run] [--help]`.
- Exit codes are the hub's table. New cases: already released `0`; existing tag without a matching release PR `1`; merged but untagged `1`; open release PR for another version `1`; open PR below a tag `2`; leftover branch `1`.
- `--dry-run` with an open PR for the requested version reports and exits `0`.
- A local release branch with commits outside the merged PR head is kept, with a warning.
- Tests run with `docker compose run --rm scripts_tests`; CI job `scripts_test` (both already exist).
