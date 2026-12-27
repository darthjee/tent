# Release Script

How `scripts/release.sh` works inside. Usage, exit codes, resuming and the manual release are in the [release runbook](../releasing.md).

## Design

- The script never deploys or publishes by itself. It pushes the tag and CI does the rest, so publishing credentials stay in CI.
- It runs on the host, with the maintainer's `git` and `gh` credentials.
- It waits for CI twice: on the PR head, and on the merge commit in `main`, which is a new commit that was never tested.
- A failure stops the script, with no automatic recovery. An open release PR is resumed by running it again.
- Tags are never moved.
- Tent has a single artifact, so there are no client packages, registry waits or target flags. The base image version (`BASE_VERSION`) is not part of a release.

> Folded from spec `docs/agents/specs/release-script/specs.md` by #431.

## Script structure

`scripts/release.sh` only sources the parts in `scripts/release/` and calls `main`.

| File | Contents |
|------|----------|
| `args.sh` | Usage text and argument parsing. |
| `preflight.sh` | Tool, `gh` authentication, clean tree and fetch checks. |
| `tags.sh` | Remote tags, version comparison and resolution, publishing the tag. |
| `summary.sh` | Release branch name, commit and PR texts, the summary shown before each confirmation. |
| `branch.sh` | Release branch, bump commit, restore of the starting branch, branch cleanup. |
| `checks.sh` | Classification of CI results. It makes no `gh` call: it reads lines of text. |
| `ci_wait.sh` | CI queries, retries and the poll loop shared by both waits. |
| `pr.sh` | Push, PR creation and the guard of the PR wait. |
| `merge.sh` | Confirmations and the squash merge. |
| `main_ci.sh` | The merge commit and the wait for its CI. |
| `resume.sh` | What an earlier run left behind. |
| `flow.sh` | `main` and the steps of the release, in order. |

- One concern per file. Each part has a header naming the globals and functions it uses.
- The scripts use `set -euo pipefail` and avoid features newer than `bash` 3.2.
- Everything is sourced before the first `git checkout`, and the entry point ends with `{ main "$@"; exit; }`, so switching branches cannot change the code being run. `scripts/bump_version.sh` is the exception: it runs from the release branch, so the copy on `origin/main` is used.
- Branch names are untrusted input: `summary.sh` parses the release branch name with a strict pattern. CI item names are never evaluated.

> Folded from spec `docs/agents/specs/release-script/specs.md` by #431.

## Flow internals

### Start-up order

1. Parse the arguments. `--help`, or no argument, prints the usage and exits.
2. **Preflight:** `git`, `gh`, `grep` and `sed` are present, `bash` is 3.2 or newer, `gh auth status` passes, the tree is clean (untracked files count) and `git fetch --prune origin` works.
3. Read the remote tags and resolve the version.
4. Record the starting branch (or commit, if detached). An `EXIT` trap restores it from here on.
5. Check what earlier runs left, in this order: already released, merged but not tagged, open release PR.
6. Only then require the version to be higher than every tag, so that the states above are recognised first.
7. Resume the open PR, or create the release branch, bump and open the PR.

A `--dry-run` goes through the same checks. It stops after the local commit or, with an open release PR, only reports it.

Only PRs with base `main`, from this repository (never forks) and from a `release/project-X.Y.Z` branch count. The open PR list reads at most 100 PRs and the merged one the 200 most recent, both counted before the branch name filter. The "already released" check looks the PR up by its branch, so old releases are still found.

### Versions and tags

- The version on `origin/main` is the `Current Version` of `README.md`. `major` gives `X+1.0.0`, `minor` gives `X.Y+1.0` and `patch` gives `X.Y.Z+1`.
- Tags are plain `X.Y.Z`, read with `git ls-remote --tags origin`, never from local tags. Other tags are ignored. Versions are compared number by number, without `sort -V`.
- The tag is lightweight, and only its own ref is pushed, with `--no-follow-tags`.
- The remote tags are read again right before pushing. A tag already on the right commit is left alone, and a local one there (an earlier push failed) is pushed. A tag, local or remote, on another commit stops the script.

### Bump

The release branch `release/project-X.Y.Z` is created from `origin/main`, and `scripts/bump_version.sh X.Y.Z` writes:

| File | What it writes |
|------|----------------|
| `README.md` | `Current Version` (the version) and `Next Release` (the version with its patch plus one) |
| `docs/guides/tent/README.md` | `Minimum version` |
| `Makefile` | `VERSION?=` |
| `source/composer.json` | `"version"` |

It checks that all four files exist and that all five patterns match before writing any, and reports every failure at once. Edits go through temporary files and the content is copied back, which keeps file modes and works with GNU and BSD `sed`. Without an argument it increments the patch, but the release script always passes the version, so running it twice is harmless.

If the bump changes nothing, the version was bumped outside the script and the run stops with `1`.

### PR and merge

- The commit message, PR title and squash subject are `Bump version to X.Y.Z`; the squash subject gets `(#N)`. The PR body states the version, the previous tag and that the script opened it.
- The merge is `gh pr merge --squash --match-head-commit <sha>`, with the head seen green.
- `gh pr create`, `gh pr merge` and the tag push are never retried. After a failed merge the PR state is queried, and the run continues if it is `MERGED`.
- The merge commit is read from the PR (retried while empty) and must be an ancestor of `origin/main`. If `main` moves on, that commit is still the one checked and tagged.

### Cleanup

The script ends once the tag is pushed, without waiting for the tag pipeline. It then deletes the release branches, since the repository does not delete branches on merge. This is best effort: a failure only warns. A local branch with commits that are not in the merged PR head is kept. On any other exit the branches are kept.

> Folded from spec `docs/agents/specs/release-script/specs.md` by #431.

## CI waiting

### What CircleCI reports

| Commit | Check runs | Commit statuses |
|--------|------------|-----------------|
| PR head | `test-and-release` (app `circleci-checks`), `Codacy*`, `GitGuardian Security Checks` | one `ci/circleci: <job>` per job |
| `main` | `test-and-release` | one `ci/circleci: <job>` per job |
| Tagged commit | `test-and-release` | the above, plus the release jobs |

`test-and-release` is the name of the only workflow in `.circleci/config.yml`.

### Classification

Both waits query the exact SHA through the REST API, paginated: `commits/<sha>/check-runs` and `commits/<sha>/status`.

| Kind | Passes | Pending | Fails |
|------|--------|---------|-------|
| Check run | `success`, `neutral`, `skipped` | not `completed` | any other conclusion |
| Commit status | `success` | `pending` | any other state |

- Green requires the `test-and-release` check run from `circleci-checks` to have concluded `success` (`neutral` or `skipped` fails), and everything not ignored to pass.
- Only `Codacy*` items are ignored.
- `GitGuardian Security Checks` counts when present but is not required, as it does not run on `main`.
- Any failed item stops the wait at once, even with the workflow still running. A malformed line counts as failed.

### Polling, retries and timeouts

- Polls are 30 seconds apart. Each wait times out after 90 intervals (45 minutes). Time is counted in intervals slept, not by the clock.
- Checks not registered yet count as pending. If `test-and-release` has not appeared after 10 minutes, the run stops with `5`.
- A failed query is never read as green. While polling it is retried on the next poll, and 10 consecutive failures stop with `1`.
- One-off queries get 3 attempts, 10 seconds apart.

### PR guard

Each poll of the PR wait first reads the PR:

| PR state | Result |
|----------|--------|
| Merged outside the script, closed, draft, or head different from the watched SHA | Stops with `5` |
| Mergeability `CONFLICTING` | Stops with `4` |
| Mergeability `UNKNOWN` | Keeps polling, even when CI is green |
| Mergeability `MERGEABLE` | Can be merged once green |

The wait on `main` has no guard.

> Folded from spec `docs/agents/specs/release-script/specs.md` by #431.

## Repository rules on `main`

There is no classic branch protection rule, but an active ruleset on the default branch requires a pull request, allows only squash merges, requires linear history and forbids deletion and force pushes. It requires zero approving reviews and no status check, so GitHub lets a PR be merged before CI passes. The script has to check CI itself.

> Folded from spec `docs/agents/specs/release-script/specs.md` by #431.

## Testing

`scripts/tests/release_test.sh` sources every file in `scripts/tests/release/` and runs each `scenario_*` function. The scenarios run `release.sh` against a stubbed `gh` and a local bare repository as `origin`, and feed sample input to the classification in `checks.sh`.

- Each scenario builds a temporary repository holding a copy of `scripts/` and the files the bump writes, with its own `HOME` and git identity. The real checkout is only read.
- The stubbed `gh` is driven by per-scenario response files. On a merge it makes a real squash commit on the bare `origin`.
- The stubbed `sleep` returns at once, which covers the timeouts. The script has no test-only environment variable.
- Confirmations read standard input, so scenarios answer them by piping.

| Where | Name | Image |
|-------|------|-------|
| `docker-compose.yml` service | `scripts_tests` | `darthjee/dev_tent-base:0.1.0` |
| `.circleci/config.yml` job | `scripts_test` | `darthjee/circleci_tent-base:0.0.1` |

The service mounts the repository read-only, has no dependencies and runs with `network_mode: none`:

```bash
docker compose run --rm scripts_tests
```

The job is in the `all_checks` anchor and in the `requires` lists of the `release-digest-tent-test-*` jobs, so the release jobs require it. See [CI](../dev-app/ci.md#release-scripts).

Known limits:

- The stub returns already filtered lines, so the `-q` expressions of the script are not covered. Check them by hand.
- The tests run on Linux with `bash` 5 only, while the script may run on macOS `bash` 3.2 and BSD `sed`. There is no macOS CI job and no `shellcheck` job: run `--dry-run` on the host after changing the scripts.

> Folded from spec `docs/agents/specs/release-script/specs.md` by #431.

## Release tag filter

The `release_filters` anchor in `.circleci/config.yml` ignores every branch and only matches tags shaped `X.Y.Z` (`/^[0-9]+\.[0-9]+\.[0-9]+$/`), so a stray tag publishes nothing. The check jobs still run on every branch and tag (`all_tags`), and the release jobs require them.

`.gitignore` ignores `frontend/dist/`, so a built setup wizard does not fail the clean-tree check. `dev/frontend/dist/` holds tracked files, so changes there do fail it.

> Folded from spec `docs/agents/specs/release-script/specs.md` by #431.
