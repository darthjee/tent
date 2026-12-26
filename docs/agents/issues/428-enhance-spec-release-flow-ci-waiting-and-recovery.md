# Issue: Enhance spec: release flow, CI waiting and recovery

**Spec hub:** [docs/agents/specs/release-script/specs.md](docs/agents/specs/release-script/specs.md)

## Description

The release flow and its failure handling are where a mistake costs the most: a tag publishes Docker images.

This issue refines the spec for #426. The spec hub is the path in this issue's `**Spec hub:**` pointer. Read the hub first; it is the source of truth.

### What to do

- Refine the part or parts named below, in place, in the hub's directory:

  - `release-flow.md`: argument validation, confirmations, `--dry-run`, merge pinning and tagging rules.
  - `ci-and-recovery.md`: check classification (including what CircleCI really reports on a PR head and on `main`), query failures, timeouts, exit codes, and every half-finished state with what the script does about it.

- Keep the hub's `## Fold map` in step with the changes: every part or section keeps a destination, or `drop`.
- If this is the enhancement that closes last, set the hub's `Status` to `Ready`. Leave it `Drafting` otherwise.

### Dependencies

The spec generation issue of #426.

## Problem

`release-flow.md` and `ci-and-recovery.md` leave open points, and the merged but untagged and already tagged cases are not workable as written.

## Expected Behavior

- The named parts are refined and consistent with the rest of the hub.
- The `## Fold map` still covers every part and section.
- The hub's `Status` is `Ready` only once the last enhancement has closed.

## Solution

### Decisions

Apply these to `release-flow.md` and `ci-and-recovery.md`, and remove the "Open points" they answer.

#### Preflight and working tree (`release-flow.md`)

- Required: `git`, `gh` (authenticated, `gh auth status`), `grep` and `sed`, plus the macOS `bash` 3.2 or newer. No `jq`: use `gh`'s own `-q`.
- The starting branch (or commit, if detached) is restored on every exit: success, failure, `--dry-run` and Ctrl-C. If the starting branch is a release branch that was just deleted, the script ends detached at `origin/main`. If the tree is dirty at that point, the script stays where it is, says so and discards nothing.
- After the tag is pushed, the local and remote release branches are deleted (best effort, a failure only warns), since the repository does not delete branches on merge. On any other exit they are kept.

#### Versions and tags (`release-flow.md`)

- The version on `origin/main` is the `Current Version` of `README.md`, as in `bump_version.sh`. `major` gives `X+1.0.0`, `minor` `X.Y+1.0`, `patch` `X.Y.Z+1`.
- Tags are read from the remote (`git ls-remote --tags origin`), not from local tags. Tags not shaped `X.Y.Z` are ignored. Versions are compared number by number, without `sort -V`.
- The tag is lightweight, like the existing ones, and only its own ref is pushed.
- The remote tag is checked again right before pushing. A local tag already on the right commit (an earlier push failed) is pushed; on another commit, the script stops.

#### Commit, PR and summary (`release-flow.md`)

- Commit message, PR title and squash subject: `Bump version to X.Y.Z` (the existing convention; the squash subject gets `(#N)`). The PR body states the version, the previous tag and that `scripts/release.sh` opened it.
- `summary.sh` builds and parses the branch name, builds the commit and PR texts, and prints the summary shown before each confirmation: version, previous tag, commits since that tag, PR URL and the SHA about to be merged or tagged.
- `--yes` skips confirmations only, never a check.
- `--dry-run` with an open release PR, or a merged untagged release, only reports the state.

#### What CircleCI reports (`ci-and-recovery.md`)

Observed on PR #432, on its merge commit `4445951` and on tag `1.5.0`:

| Commit | Check runs | Commit statuses |
| --- | --- | --- |
| PR head | `test-and-release` (app `circleci-checks`), three `Codacy*`, `GitGuardian Security Checks` | one `ci/circleci: <job>` per job |
| `main` | `test-and-release` | one `ci/circleci: <job>` per job |
| tagged commit | `test-and-release` | the above, plus the release jobs |

A run takes about 16 minutes, so the 45 minute timeout stays.

#### Check classification (`ci-and-recovery.md`)

- Both waits query the exact SHA through the REST API, paginated: `commits/<sha>/check-runs` (latest runs) and `commits/<sha>/status`. `checks.sh` receives them as lines of kind, name and state.
- Check run: not `completed` is pending; `success`, `neutral` and `skipped` pass; any other conclusion fails.
- Status: `success` passes, `pending` is pending, `failure` and `error` fail.
- Green: `test-and-release` from `circleci-checks` concluded `success` (`neutral` or `skipped` is not enough) and everything not ignored passes.
- Only `Codacy*` is ignored. `GitGuardian` counts when present, but is not required, as it does not run on `main`.
- Any failed item stops the wait at once, even with the workflow still running.

#### Waiting, retries and timeouts (`ci-and-recovery.md`)

- Checks not registered yet count as pending. If `test-and-release` has not appeared after 10 minutes, stop with `5`.
- A failed query while polling is retried on the next poll; 10 consecutive failures stop with `1`. That time counts against the 45 minutes.
- One-off queries get 3 attempts, 10 seconds apart.
- `gh pr create`, `gh pr merge` and the tag push are never retried. After a failed merge, the PR state is queried again, and the script continues if it is `MERGED`.
- During the PR wait, a head different from the watched SHA stops with `5` (run again to resume). Mergeability `UNKNOWN` keeps polling; `CONFLICTING` stops with `4`; merging requires `MERGEABLE`.
- The merge commit is read from the PR (retried while empty) and must be an ancestor of `origin/main`. If `main` moves on, that commit is still the one checked and tagged.

#### Exit codes (`ci-and-recovery.md`)

| Code | Meaning |
| --- | --- |
| `0` | Released, already released, dry run or help |
| `1` | General failure, including an existing tag on another commit, repeated query failures and a half-finished state that needs manual action |
| `2` | Wrong arguments, or a version not higher than the existing tags |
| `3` | CI failed |
| `4` | Conflicts |
| `5` | Cannot merge (including a closed or draft PR, or a moved head), or timed out |
| `6` | Confirmation declined or no input (new) |

Ctrl-C keeps the shell's `130`.

#### Start-up order and half-finished states (`ci-and-recovery.md`)

State is checked before the "higher than every tag" rule, in this order:

1. **Already released:** an explicit `X.Y.Z` whose tag is on the merge commit of its release PR exits `0`. A tag on any other commit exits `1`.
2. **Merged, not tagged:** take the highest version among merged release PRs (base `main`, same repository, branch matching the strict pattern). If it has no remote tag:
   - the argument is that version or a lower one, or `major`/`minor`/`patch`: stop with `1`;
   - the argument is an explicit higher version: warn that the older one is being skipped, and continue. This avoids blocking forever after a broken `main`.
   - When stopping, check that merge commit's CI once. Only if green, print `git fetch origin && git tag X.Y.Z <sha> && git push --no-follow-tags origin refs/tags/X.Y.Z`. Otherwise print the state and both ways out (re-run CI, or release a higher explicit version), with no tag command.
3. **Open release PR:** for the requested version, resume at the PR wait; for another version, stop with `1` and print its URL. Only PRs from this repository count.
4. **Release branch of the requested version with no open PR** (local or remote; left by `--dry-run`, an early failure or a closed PR): stop with `1` and print the `git branch -D` and `git push origin --delete` commands that apply.

| Other stop | What the script leaves and says |
| --- | --- |
| CI red, conflicts or timeout on the PR | PR open; fix or re-run CI and run again, or close the PR and delete the branch |
| Declined before merge | PR open; run again to resume |
| CI red or timeout on `main`, or declined before the tag | merged, untagged; case 2 above |
| Tag push failed | local tag kept; print the push command |
| Version already on `origin/main`, nothing to bump | exit `1`, say it was bumped outside the script and must be tagged by hand |

### Alternatives rejected

- Reading `gh pr view`'s `statusCheckRollup`: it only covers the PR, so `main` would need a second code path.
- Blocking every release while an older one is untagged: a broken `main` would need a tag on a bad commit to get unstuck.
- Staying on the release branch after `--dry-run`: the printed branch name is enough to inspect it.

### Fold map and status

No part or `##` destination is added or removed, so the `## Fold map` rows stay valid. The `Status` stays `Drafting` while #429 is open.

### For #429

The stubbed tests should cover each classification rule, each exit code and each half-finished state above.
