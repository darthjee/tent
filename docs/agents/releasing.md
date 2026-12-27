# Releasing Tent

`scripts/release.sh` releases Tent: it bumps the version, opens the pull request, waits for CI, squash merges, waits for CI on `main` and pushes the tag. The tag pipeline then publishes.

The script runs on the host, not in Docker, as it needs the maintainer's `git` and `gh` credentials. Its internals are in [Release Script](architecture/release-script.md).

## Before releasing

- Required on the host: `git`, `gh` (authenticated, see `gh auth status`), `grep`, `sed` and `bash` 3.2 (the macOS one) or newer. `jq` is not needed.
- The working tree must be clean. Untracked files count.
- Commit or discard changes to `dev/frontend/dist/`. Files there are tracked, and building `dev/frontend/` can change them.
- After changing the release scripts, run `--dry-run` on the host first. CI tests them on Linux with `bash` 5 and GNU `sed` only.

## Usage

```bash
scripts/release.sh <X.Y.Z|major|minor|patch> [--yes] [--dry-run] [--help]
```

| Argument | Meaning |
|----------|---------|
| `X.Y.Z` | Release this version. |
| `major`, `minor`, `patch` | Count from the version on `origin/main`: `X+1.0.0`, `X.Y+1.0` and `X.Y.Z+1`. |
| `--yes` | Skip the confirmations, including the one before the tag, which publishes. No check is skipped. |
| `--dry-run` | Stop after the local commit: no push, PR, merge or tag. When there is an earlier run to resume or finish, only report it. |
| `--help` | Print the usage. Running with no argument does the same. |

The version must be higher than every existing tag, apart from the cases under [Resuming](#resuming).

The run goes through these steps:

1. Create `release/project-X.Y.Z` from `origin/main`, bump the version and commit `Bump version to X.Y.Z`.
2. Push the branch, open the PR and wait for CI on it.
3. Ask for confirmation and squash merge.
4. Wait for CI on the merge commit in `main`.
5. Ask for confirmation, then tag the merge commit and push the tag. This publishes.
6. Delete the local and remote release branches.

Only `y` or `yes` confirms. Any other answer, including no input, stops with `6`.

Each CI wait times out after 45 minutes, or after 10 if `test-and-release` never appears. The script does not wait for the tag pipeline: it prints where to follow it.

The starting branch is restored on every exit. If the run started on the release branch and finishes the release, it ends detached at `origin/main`. If the tree is dirty at the end, the script stays where it is and discards nothing.

After the release, a local release branch with commits that are not in the merged PR head is kept, with a warning. Check those commits before deleting it with `git branch -D`.

A `--dry-run` with nothing to resume leaves the local release branch behind. Delete it before the next run:

```bash
git branch -D release/project-X.Y.Z
```

> Folded from spec `docs/agents/specs/release-script/specs.md` by #431.

## Exit codes

| Code | Meaning |
|------|---------|
| `0` | Released, already released, dry run or help. |
| `1` | General failure: an existing tag on another commit, repeated query failures, or a state that needs manual action. |
| `2` | Wrong arguments, or a version not higher than the existing tags. |
| `3` | CI failed. |
| `4` | Conflicts. |
| `5` | Cannot merge (including a closed or draft PR, or a moved head), or timed out. |
| `6` | Confirmation declined or no input. |

Ctrl-C exits with `130`.

> Folded from spec `docs/agents/specs/release-script/specs.md` by #431.

## Resuming

On failure the script prints the reason, and the PR URL when there is one. It recovers nothing by itself: fix the cause and run it again. A second run looks at what the earlier one left, in this order.

| State | What a second run does |
|-------|------------------------|
| The explicit `X.Y.Z` is tagged on the merge commit of its release PR | Says it is already released and exits `0`. |
| The explicit `X.Y.Z` is tagged on any other commit | Stops with `1`. Tags are never moved. |
| The highest merged release has no tag | See [Merged but untagged](#merged-but-untagged). |
| An open release PR for the requested version | Resumes at the CI wait, with no new bump or PR. |
| An open release PR for another version | Stops with `1` and prints its URL. Merge or close it first. |
| A release branch of the requested version, local or remote, with no open PR | Stops with `1` and prints the commands that delete it. |

Only PRs with base `main`, from this repository and from a `release/project-X.Y.Z` branch count.

An open release PR whose version is lower than an existing tag cannot be resumed (exit `2`): close it and delete its branch.

### Stops and what to do

| Stop | State left | What to do |
|------|------------|------------|
| CI failed, conflicts or timeout on the PR | PR open | Fix or re-run CI and run again, or close the PR and delete the branch. |
| Declined before the merge | PR open | Run again. |
| PR merged outside the script during the CI wait (exit `5`) | Merged, untagged | See [Merged but untagged](#merged-but-untagged). |
| CI failed, timeout or declined after the merge | Merged, untagged | See [Merged but untagged](#merged-but-untagged). |
| Tag push failed | Local tag kept | Run the printed command: `git push --no-follow-tags origin refs/tags/X.Y.Z`. |
| Nothing to bump | The version is already on `origin/main` | It was bumped outside the script: tag it by hand. |

### Merged but untagged

When the highest merged release has no tag, a run stops with `1`, unless it was given an explicit higher version. In that case it warns that the older one is skipped, and continues.

When it stops, it checks the CI of the merge commit once:

- **Green:** it prints the command that finishes the release:

  ```bash
  git fetch origin && git tag X.Y.Z <sha> && git push --no-follow-tags origin refs/tags/X.Y.Z
  ```

  If the local tag is already there, it prints only the push.

- **Not green:** re-run CI on that commit and run again, or release a higher explicit version.

> Folded from spec `docs/agents/specs/release-script/specs.md` by #431.

## Releasing by hand

Use the same branch name, so that the script still recognises the release later.

1. Start from an up to date `main`:

   ```bash
   git fetch origin
   git checkout -b release/project-X.Y.Z origin/main
   ```

2. Bump and commit:

   ```bash
   scripts/bump_version.sh X.Y.Z
   git add README.md docs/guides/tent/README.md Makefile source/composer.json
   git commit -m "Bump version to X.Y.Z"
   ```

3. Push and open the PR:

   ```bash
   git push origin release/project-X.Y.Z
   gh pr create --base main --head release/project-X.Y.Z --title "Bump version to X.Y.Z" --body "Release X.Y.Z"
   ```

4. Wait for CI on the PR. `test-and-release` must pass. GitHub lets a PR be merged before CI passes, so check it yourself.
5. Squash merge the PR.
6. Wait for CI on the merge commit in `main`: it is a new commit.
7. Tag the merge commit and push only that tag:

   ```bash
   git fetch origin
   git tag X.Y.Z <merge commit sha>
   git push --no-follow-tags origin refs/tags/X.Y.Z
   ```

8. Delete the release branch, locally and on `origin`.

If a merged release was left untagged and you release a higher version by hand without a `release/project-X.Y.Z` PR, `major`, `minor` and `patch` keep stopping, as the untagged one is still the highest merged release. This ends once a higher explicit `X.Y.Z` is released with the script.
