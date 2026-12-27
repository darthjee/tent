# Stubs and wait scenarios

- `scripts/tests/release/stubs/gh` (executable): handles `pr view` (state query and merge commit query, told apart by `--json`) and `api` (check runs and statuses). Each query has a directory of numbered responses, each with an output and an exit status; the last one repeats. It logs every call and exits non-zero on an unknown command.
- `scripts/tests/release/stubs/sleep` (executable): logs its argument and returns.
- A stub helper file in `scripts/tests/release/` writes responses, puts `stubs/` first in `PATH` and runs a wait in a fresh `bash` with `set -euo pipefail`, sourcing the parts from the fixture copy and capturing the status, stdout and stderr.
- A fixture helper creates a local bare `origin` with a `main` commit, for the merge commit cases.
- `scripts/tests/release/wait_scenarios.sh`: green; red (with the workflow still pending); conflicts; moved head; closed, draft and merged PR; `UNKNOWN` then `MERGEABLE`; required check never registered (`5` after 20 intervals); registered late; timeout (90 intervals of 30 s); 10 consecutive failures (`1`); a failure then success; a failed statuses query with green check runs is not green; `main` wait green and red; one-off retries; empty merge commit; merge commit not an ancestor.

Helper files are sourced by `release_test.sh` through `release/*.sh`; only `scenario_*` functions run. `release_test.sh`, `docker-compose.yml` and CircleCI need no change.

Relies on: [Testing](../../../specs/release-script/testing-and-repo-changes.md#testing)

## Files to Change
- `scripts/tests/release/stubs/gh`, `scripts/tests/release/stubs/sleep` — new stubs
- `scripts/tests/release/ci_stubs.sh` — new stub helpers
- `scripts/tests/release/fixture.sh` — bare `origin` helper
- `scripts/tests/release/wait_scenarios.sh` — new scenarios
