# Waiting for CI, stopping and resuming

Part of the [release script spec](specs.md). The steps that wait for CI are in [release-flow.md](release-flow.md).

## Waiting for CI

The script waits twice: on the PR head, and on the merge commit in `main`. Poll every 30 seconds, with a 45 minute timeout for each wait. A run takes about 16 minutes.

## What CircleCI reports

Observed on PR #432, on its merge commit `4445951` and on tag `1.5.0`:

| Commit | Check runs | Commit statuses |
| --- | --- | --- |
| PR head | `test-and-release` (app `circleci-checks`), three `Codacy*`, `GitGuardian Security Checks` | one `ci/circleci: <job>` per job |
| `main` | `test-and-release` | one `ci/circleci: <job>` per job |
| tagged commit | `test-and-release` | the above, plus the release jobs |

`test-and-release` is the name of the only workflow in `.circleci/config.yml`.

## Check classification

Both waits query the exact SHA through the REST API, paginated: `commits/<sha>/check-runs` (latest runs) and `commits/<sha>/status`. `checks.sh` receives the results as lines of kind, name and state.

| Kind | Passes | Pending | Fails |
| --- | --- | --- | --- |
| Check run | `success`, `neutral`, `skipped` | not `completed` | any other conclusion |
| Commit status | `success` | `pending` | `failure`, `error` |

- Green requires the `test-and-release` check run from the `circleci-checks` app to have concluded `success` (`neutral` or `skipped` is not enough), and everything not ignored to pass.
- Only `Codacy*` is ignored.
- `GitGuardian Security Checks` counts when present, but is not required, as it does not run on `main`.
- Any failed item stops the wait at once, even with the workflow still running.

## Waiting, retries and timeouts

- Checks not registered yet count as pending. If `test-and-release` has not appeared after 10 minutes, stop with `5`.
- A failed query is never read as green.
- A failed query while polling is retried on the next poll. 10 consecutive failures stop with `1`. That time counts against the 45 minutes.
- One-off queries get 3 attempts, 10 seconds apart.
- `gh pr create`, `gh pr merge` and the tag push are never retried. After a failed merge, the PR state is queried again, and the script continues if it is `MERGED`.
- During the PR wait:
  - a head different from the watched SHA stops with `5` (run again to resume);
  - a closed or draft PR stops with `5`;
  - mergeability `UNKNOWN` keeps polling;
  - mergeability `CONFLICTING` stops with `4`;
  - merging requires `MERGEABLE`.
- The merge commit is read from the PR (retried while empty) and must be an ancestor of `origin/main`. If `main` moves on, that commit is still the one checked and tagged.

## Exit codes

| Code | Meaning |
| --- | --- |
| `0` | Released, already released, dry run or help |
| `1` | General failure, including an existing tag on another commit, repeated query failures and a half-finished state that needs manual action |
| `2` | Wrong arguments, or a version not higher than the existing tags |
| `3` | CI failed |
| `4` | Conflicts |
| `5` | Cannot merge (including a closed or draft PR, or a moved head), or timed out |
| `6` | Confirmation declined or no input |

Ctrl-C keeps the shell's `130`.

## Stopping

On failure the script prints the reason and the PR URL, when there is one, then exits. There is no automatic recovery. The branch checked out afterwards is described in [release-flow.md](release-flow.md#preflight-and-working-tree).

## Start-up order

The state of earlier releases is checked before the rule that the version must be higher than every tag, in this order:

1. **Already released:** an explicit `X.Y.Z` whose tag is on the merge commit of its release PR exits `0`. A tag on any other commit exits `1`.
2. **Merged, not tagged:** see [below](#merged-not-tagged).
3. **Open release PR:** for the requested version, resume at the PR wait, without bumping again. For another version, stop with `1` and print its URL. Only PRs from this repository count, never PRs from forks.
4. **Release branch of the requested version with no open PR** (local or remote; left by `--dry-run`, an early failure or a closed PR): stop with `1` and print the `git branch -D` and `git push origin --delete` commands that apply.

### Merged, not tagged

Take the highest version among merged release PRs (base `main`, same repository, branch matching the strict pattern). If that version has no remote tag:

- If the argument is that version or a lower one, or `major`, `minor` or `patch`, stop with `1`.
- If the argument is an explicit higher version, warn that the older one is being skipped, and continue. This avoids blocking forever after a broken `main`.

When stopping, check the CI of that merge commit once:

- If it is green, print the command that finishes the release by hand:

  ```bash
  git fetch origin && git tag X.Y.Z <sha> && git push --no-follow-tags origin refs/tags/X.Y.Z
  ```

- Otherwise print the state and both ways out (re-run CI, or release a higher explicit version), with no tag command.

## Other stops

| Stop | What the script leaves and says |
| --- | --- |
| CI red, conflicts or timeout on the PR | PR open; fix or re-run CI and run again, or close the PR and delete the branch |
| Declined before merge | PR open; run again to resume |
| CI red or timeout on `main`, or declined before the tag | Merged, untagged; see [Merged, not tagged](#merged-not-tagged) |
| Tag push failed | Local tag kept; print the push command |
| Version already on `origin/main`, nothing to bump | Exit `1`; say it was bumped outside the script and must be tagged by hand |
