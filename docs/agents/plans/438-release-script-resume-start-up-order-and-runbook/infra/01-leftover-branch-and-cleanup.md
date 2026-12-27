# Leftover branch and safe cleanup

- `check_no_release_branch` checks both the local and the remote branch before returning, and prints the commands that apply: `git branch -D release/project-X.Y.Z` and/or `git push origin --delete release/project-X.Y.Z`. Still exit `1`.
- `delete_release_branches` takes the merged PR head too:
  - if the starting branch is the release branch, check out `origin/main` detached first, and update `START_BRANCH`/`START_COMMIT` so the EXIT trap stays there;
  - delete the local branch only if it exists and `git merge-base --is-ancestor <branch> <head>`; if it holds other commits, keep it and warn;
  - a missing local branch warns nothing.

Scenarios: leftover local, remote and both (commands printed); start on the release branch; local branch ahead of the head (kept); no local branch.

Relies on: [Start-up order](../../../specs/release-script/ci-and-recovery.md#start-up-order), [Preflight and working tree](../../../specs/release-script/release-flow.md#preflight-and-working-tree).

## Files to Change
- `scripts/release/branch.sh` — both changes above
- `scripts/release/flow.sh` — pass the head to `delete_release_branches`
- `scripts/tests/release/` — scenarios
