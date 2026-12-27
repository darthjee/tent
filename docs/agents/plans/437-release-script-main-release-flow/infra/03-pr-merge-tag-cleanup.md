# PR, merge, tag and cleanup

- `pr.sh`: add the push of the branch and `gh pr create --base main --head <branch> --title ... --body ...`. Take the PR number from the printed URL and check it is numeric. Never retried. Then `wait_for_pr_checks <pr> <local head sha>`, exiting with its code.
- `merge.sh`:
  - Confirmation helper: only `y`/`yes`, any case, confirms; anything else or end of input exits `6`. `--yes` skips it.
  - `gh pr merge <pr> --squash --match-head-commit <sha> --subject "Bump version to X.Y.Z (#<pr>)" --body ""`, never retried. On failure read `gh pr view <pr> --json state`: `MERGED` continues, another state exits `5`, an unreadable one exits `1`.
- `flow.sh`: after the merge, `read_merge_commit`, then `wait_for_main_checks` on it (`main_ci.sh`), then summary and confirmation before the tag.
- `tags.sh` (second half): check the remote tag again right before pushing. Already on the merge commit: push nothing and continue to the cleanup. A tag, local or remote, on another commit: exit `1`. Otherwise `git tag --no-sign X.Y.Z <sha>` (reuse a local one on that commit) and `git push --no-follow-tags origin refs/tags/X.Y.Z`; a failed push exits `1`, keeps the local tag and prints the command. Print `https://app.circleci.com/pipelines/github/darthjee/tent`.
- Cleanup, only after the tag is on the remote: leave the release branch (restore), then delete it locally and on `origin`. Best effort: a failure only warns.
- Every failure prints the reason and, once there is one, the PR URL.

Relies on: [Flow](../../../specs/release-script/release-flow.md#flow), [Versions and tags](../../../specs/release-script/release-flow.md#versions-and-tags), [Waiting, retries and timeouts](../../../specs/release-script/ci-and-recovery.md#waiting-retries-and-timeouts), [Exit codes](../../../specs/release-script/ci-and-recovery.md#exit-codes)

## Files to Change
- `scripts/release/pr.sh` — PR creation.
- `scripts/release/merge.sh` — new part.
- `scripts/release/tags.sh`, `branch.sh`, `flow.sh` — tag, cleanup and wiring.
