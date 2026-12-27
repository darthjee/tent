# Release scenarios

Run the whole `release.sh` against the stubs and the bare `origin`.

- Extend `stubs/gh`, keeping the current queries working: `auth status`; `pr create` (prints a PR URL and, unless a scenario already set responses, writes `pr_state` from the head on the bare `origin`); `pr merge` (checks `--match-head-commit`, makes a real squash commit on `origin`'s `main`, writes `merge_commit`); `pr view --json state`. Scenarios must be able to make create or merge fail, and to create a tag on `origin` during the run.
- Add a helper that runs `release.sh` in the fixture with the stubs first in `PATH` and the given standard input.
- Scenarios:
  - Arguments: none, `--help`, bad argument, version not higher than the tags.
  - Preflight: dirty tree, including an untracked file; starting branch restored on exit, also from a detached HEAD.
  - Happy path: bump, PR, merge, tag, release branches deleted, starting branch restored; `major`/`minor`/`patch`.
  - `--dry-run` stops after the local commit; the leftover branch stops the next run.
  - Declined or no input before the merge and before the tag.
  - PR wait stop and `main` CI red, checking exit codes only (the wait itself is already covered).
  - Failed merge (state `MERGED` and not).
  - Tags: on another commit, already on the merge commit, rejected push (a hook on the bare `origin`).
  - Nothing to bump.

Relies on: [Testing](../../../specs/release-script/testing-and-repo-changes.md#testing)

## Files to Change
- `scripts/tests/release/stubs/gh` — the new commands.
- `scripts/tests/release/release_stubs.sh`, `release_scenarios.sh`, `release_stop_scenarios.sh` — new, one concern per file (the entry point sources `release/*.sh` by itself).
