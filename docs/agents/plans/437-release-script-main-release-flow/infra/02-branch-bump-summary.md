# Branch, bump and summary

- `branch.sh`:
  - If `release/project-X.Y.Z` exists locally or on `origin`, exit `1` with a short reason, before creating anything. No delete commands (they come with the resume issue). A failed remote query is not "no branch".
  - Record the starting branch, or commit if detached, then set the traps: `EXIT` restores it without changing the exit status; `INT` does `exit 130`.
  - Restore: stay and say so if the tree is dirty (discard nothing); end detached at `origin/main` if the starting branch is a release branch that was just deleted.
  - Create the branch with `git checkout --no-track -b <branch> origin/main`.
  - Run `scripts/bump_version.sh X.Y.Z`; a failure exits `1`. No change at all means exit `1`, saying it was bumped outside the script and must be tagged by hand; the branch is kept. Otherwise commit `Bump version to X.Y.Z`.
- `summary.sh`: build the branch name and parse it with a strict pattern (untrusted input); build the commit title and the PR body (version, previous tag, opened by `scripts/release.sh`); print the summary shown before each confirmation (version, previous tag, commits since it, PR URL, SHA). With no earlier tag, say so and list no commits; if the tag's commit is missing locally, warn instead of failing.
- `flow.sh`: `--dry-run` stops here with exit `0`: no push, PR, merge or tag.

Relies on: [Flow](../../../specs/release-script/release-flow.md#flow), [Preflight and working tree](../../../specs/release-script/release-flow.md#preflight-and-working-tree), [Commit, PR and summary](../../../specs/release-script/release-flow.md#commit-pr-and-summary), [The version bump](../../../specs/release-script/release-flow.md#the-version-bump)

## Files to Change
- `scripts/release/branch.sh`, `summary.sh` — new parts.
- `scripts/release/flow.sh` — wire the branch, bump and dry run.
