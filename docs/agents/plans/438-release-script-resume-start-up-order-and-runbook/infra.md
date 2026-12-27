# infra Plan: Release script: resume, start-up order and runbook

Main plan: [plan.md](plan.md)

## Shared contracts

`infra` produces the behaviour that `architect` documents:

- Command line is unchanged: `scripts/release.sh <X.Y.Z|major|minor|patch> [--yes] [--dry-run] [--help]`.
- Exit codes are the hub's table. New cases: already released `0`; existing tag without a matching release PR `1`; merged but untagged `1`; open release PR for another version `1`; open PR below a tag `2`; leftover branch `1`.
- `--dry-run` with an open PR for the requested version reports and exits `0`.
- A local release branch with commits outside the merged PR head is kept, with a warning.
- Tests run with `docker compose run --rm scripts_tests`; CI job `scripts_test` (both already exist).

Spec: [Release script](docs/agents/specs/release-script/specs.md)
Spec revision: `sha256:df0b64a3b744865beb25c4b5169f56234f45dd84b1ccf9fc55517242f5ef4674`
The spec wins on technical detail; the issue on scope.

## Steps

- [01 — Leftover branch and safe cleanup](infra/01-leftover-branch-and-cleanup.md)
- [02 — Resume an open release PR](infra/02-resume-open-pr.md)
- [03 — Already released and merged but untagged](infra/03-released-and-untagged.md)

## CI Checks
- `scripts/`: `docker compose run --rm scripts_tests` (CI job: `scripts_test`)

## Notes
- Each step carries its own scenarios, so each is one atomic commit.
- Stay within `bash` 3.2: no associative arrays, no `mapfile`. The script runs on the host.
- Source `resume.sh` in `release.sh` before the first checkout; keep files under about 200 lines and keep the header listing globals and functions up to date.
- The `-q` expressions are not covered by the stub: check the `gh pr list` ones by hand against the real repository (read only).
