**Spec hub:** [docs/agents/specs/release-script/specs.md](docs/agents/specs/release-script/specs.md)

## Context

The release script must check CI itself, as `main` requires no status check. This part is built before the release flow, so the flow never merges without it.

This issue implements part of the spec for #430. The spec hub is the path in this issue's `**Spec hub:**` pointer. The hub is the technical source of truth: where it and this issue disagree on technical detail, the hub wins.

**Implements:** [Waiting for CI](docs/agents/specs/release-script/ci-and-recovery.md#waiting-for-ci), [Check classification](docs/agents/specs/release-script/ci-and-recovery.md#check-classification), [Waiting, retries and timeouts](docs/agents/specs/release-script/ci-and-recovery.md#waiting-retries-and-timeouts), [Exit codes](docs/agents/specs/release-script/ci-and-recovery.md#exit-codes)

## What to do

- Add `scripts/release/checks.sh`, which classifies lines of text and makes no `gh` call.
- Add the waits for the PR head and for the merge commit in `main`, with their polling, timeouts and retries, and the exit codes they use.
- Add the stubbed `gh` and `sleep`, and the scenarios for the classification and the waits.
- Agent: `infra`.

- Carry the `**Implements:**` links above to the hub sections this issue implements.

## Acceptance criteria

- Every row of the classification table, the required `test-and-release` check and the `Codacy*` exclusion are tested.
- A failed query is never read as green.
- The waits stop with the exit codes of the spec.
- The scripts tests pass.

## Dependencies

Blocked by: Prepare the repository for the release script.

## Decisions

These fill gaps the hub leaves open. The hub still wins where they disagree.

### Scope

- `release.sh`, opening the PR, merging and tagging belong to "Release script: main release flow". Start-up order belongs to the resume issue.
- This issue adds `scripts/release/checks.sh` (classification), `ci_wait.sh` (queries, one-off retries and the shared poll loop), `pr.sh` (only the PR wait) and `main_ci.sh` (merge commit and the wait on `main`). `ci_wait.sh` is not in the hub's file list: it keeps one concern per file, as both waits share the loop.
- The one-off query retry (3 attempts, 10 seconds apart) is added here, for the later parts to reuse.
- The waits `return` their exit code (`0`, `1`, `3`, `4`, `5`) and print the reason to stderr. They never call `exit`; printing the PR URL and exiting is left to the main flow. They handle errors explicitly, as `set -e` is off inside a function called from a condition.

### Input of `checks.sh`

- One line per item, tab separated: kind, state, name. The name is last, as it may contain spaces.
- Kind is `check:<app slug>` for a check run, which carries the app that the required check needs, or `status` for a commit status.
- The state of a check run is its conclusion when `completed`, and `pending` otherwise. This is done in the `-q` expression, so a new GitHub run status is never read as a failure.
- Names are untrusted: read with `read -r`, never evaluated. No feature newer than `bash` 3.2.

### Verdict of `checks.sh`

| Verdict | When |
| --- | --- |
| `red` | Any item not ignored failed. The failed names are reported. |
| `missing` | Nothing failed and there is no `test-and-release` check run from `circleci-checks` |
| `pending` | Nothing failed, the required check is there and something is pending |
| `green` | The required check is `success` and everything not ignored passes |

- `red` wins over every other verdict.
- A required check concluded `neutral` or `skipped` is `red`: it is finished and cannot become green.
- `Codacy*` is a case-sensitive name prefix, ignored for both kinds.
- A `test-and-release` from another app is an ordinary item and does not satisfy the requirement.
- Empty input is `missing`. An unknown state or kind, or a malformed line, is `red`.

### Waiting

- A poll fails if any of its queries fails (PR, check runs or statuses), even after partial output. It is never classified. Failed polls are counted consecutively, and a successful one resets the count.
- Queries use `--paginate` with `per_page=100`.
- Timeouts count polls: 90 for the 45 minutes, 20 for the 10 minutes of the missing required check. Failed polls count in both, but the missing check only stops the wait on a successful poll.
- Order of evaluation on a PR poll: closed or draft (`5`), moved head (`5`), `CONFLICTING` (`4`), `red` (`3`), `green` and `MERGEABLE` (`0`). Anything else keeps polling.
- A PR found `MERGED` during the PR wait is not open: stop with `5` and say it was merged outside the script.
- The wait on `main` has no PR checks: `red` is `3`, a timeout or a required check never registered is `5`, 10 consecutive failures are `1`.
- An empty merge commit counts as a failed attempt of the one-off query. If it is still empty, or the commit is not an ancestor of `origin/main` after a fetch, stop with `1`.
- Progress is printed when the verdict or the list of pending names changes, not on every poll.

### Testing

- There is no `release.sh` yet, so scenarios source the parts from the fixture copy and call the waits in a `set -euo pipefail` shell, with the stubs first in `PATH`.
- The stubbed `gh` answers only the reads used here, from a numbered sequence of responses and exit statuses per query, repeating the last one. It logs its calls and fails on an unknown command. The main flow issue extends it.
- The stubbed `sleep` records its durations, so intervals are asserted.
- The fixture gains a helper creating the local bare `origin`, needed for the merge commit ancestry.
- Besides the classification, scenarios cover each wait outcome: green, red, conflicts, moved head, closed, draft and merged PR, `UNKNOWN` then `MERGEABLE`, required check never registered, timeout, 10 consecutive failures, a failure followed by success, and the merge commit cases.
- The new stubs are executable. No change to `docker-compose.yml` or CircleCI is needed.

### Compatibility and security

- Only new files under `scripts/`: no existing behavior changes.
- About three API calls per 30 seconds, well within GitHub's rate limit.
- No credentials or network in the tests.
