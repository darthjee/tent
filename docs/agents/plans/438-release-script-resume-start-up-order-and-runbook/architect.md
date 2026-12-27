# architect Plan: Release script: resume, start-up order and runbook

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

## Implementation Steps

### Step 1 — Release runbook
Write `docs/agents/releasing.md`: requirements (host `git`, authenticated `gh`, `bash` 3.2), usage and options, exit codes, resuming (every stop, including merged but untagged), and the manual release (bump, PR, CI, squash merge, CI on `main`, tag, push). Also say to commit or discard `dev/frontend/dist/` changes first, to run `--dry-run` on the host after changing the release scripts, and that releasing a higher version by hand keeps `patch`/`minor`/`major` stopping until a higher `X.Y.Z` is released with the script. Write it against the merged behaviour of `infra`'s work.
Relies on: [Documentation](../../specs/release-script/testing-and-repo-changes.md#documentation), [Other stops](../../specs/release-script/ci-and-recovery.md#other-stops), [Command line](../../specs/release-script/release-flow.md#command-line).

### Step 2 — Link and record
In `AGENTS.md`: add the runbook to the agent docs table, record `scripts/release.sh` as a host exception to the Docker-only rule, and add the `scripts_tests` command under `## Commands`. In `docs/agents/dev-app/ci.md`: document the `scripts_test` job.
Relies on: [Documentation](../../specs/release-script/testing-and-repo-changes.md#documentation).

## Files to Change
- `docs/agents/releasing.md` — new runbook
- `AGENTS.md` — link, exception, command
- `docs/agents/dev-app/ci.md` — `scripts_test` job

## Notes
- Folding the spec into `docs/agents/architecture/release-script.md` is out of scope.
