# Write the architecture doc
Create `docs/agents/architecture/release-script.md` with the internals, rewritten in present tense from the spec and checked against `scripts/`, `.circleci/config.yml` and `docker-compose.yml`. Do not paste the spec. Do not repeat usage, exit codes or recovery steps: link to `../releasing.md`.

Cover:
- Design decisions: never deploys or publishes by itself, runs on the host, waits for CI twice, no automatic recovery, tags are never moved.
- Script structure: every file in `scripts/release/`, including `ci_wait.sh` and `flow.sh` (not in the spec's list), sourcing before the first checkout, the `{ main "$@"; exit; }` entry point, `set -euo pipefail`.
- Flow internals: preflight, start-up order, versions and tags, bump (`scripts/bump_version.sh`, checks all files before writing), squash merge with `--match-head-commit`, merge commit read from the PR, branch cleanup.
- CI waiting: what CircleCI reports, check classification, polling, retry and timeout values, the PR guard (a PR merged outside the script also stops with `5`).
- The ruleset on `main` (PR required, squash only, linear history, no deletion or force push, no required approval or status check).
- Testing: `scripts/tests/`, stubs, the `scripts_tests` service and `scripts_test` job, known limits (Linux `bash` 5 only, `-q` expressions not covered).
- Release tag filter in `release_filters`.

Also add its link to the topic list in `docs/agents/architecture.md`. End each section that received spec content with the provenance footer.

Relies on: [release-flow.md](../../../specs/release-script/release-flow.md), [ci-and-recovery.md](../../../specs/release-script/ci-and-recovery.md), [testing-and-repo-changes.md](../../../specs/release-script/testing-and-repo-changes.md)

## Files to Change
- `docs/agents/architecture/release-script.md` — new.
- `docs/agents/architecture.md` — link the new doc.
