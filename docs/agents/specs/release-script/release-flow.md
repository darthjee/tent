# Release flow

Part of the [release script spec](specs.md).

## Command line

```text
scripts/release.sh <X.Y.Z|major|minor|patch> [--yes] [--dry-run] [--help]
```

- With no arguments the script only prints the usage. Nothing is ever released by default.
- `major`, `minor` and `patch` count from the version on `origin/main`.
- The resulting version must be higher than every existing tag. The script checks the state of earlier releases before applying this rule; see [ci-and-recovery.md](ci-and-recovery.md#start-up-order).
- `--dry-run` stops after the local commit: no push, PR, merge or tag. With an open release PR, or a merged but untagged release, it only reports the state.
- `--yes` skips confirmations only, never a check. This includes the confirmation before the tag, which publishes. The help text says so.

The script runs on the host, as it needs the maintainer's `git` and `gh` credentials.

## Flow

1. **Preflight:** see [Preflight and working tree](#preflight-and-working-tree).
2. **Branch:** `release/project-X.Y.Z`, created from `origin/main`.
3. **Bump and commit:** run `scripts/bump_version.sh` with the explicit version and commit. If there is nothing to change, the version is already on `origin/main`: it was bumped outside the script, so stop with `1` and say that it must be tagged by hand.
4. **PR:** push the branch and open the pull request with `gh`.
5. **Wait for CI on the PR.** See [ci-and-recovery.md](ci-and-recovery.md).
6. **Confirm and squash merge,** with `--match-head-commit` set to the head commit seen green.
7. **Wait for CI on the merge commit** in `main`, since it is a new commit that was never tested.
8. **Confirm and tag** the PR's merge commit, read from GitHub. Push the tag explicitly, with `--no-follow-tags`.

The script ends once the tag is pushed and prints where to follow the tag pipeline. It does not wait for that pipeline.

Confirmations treat no input as "no". A declined confirmation exits with code `6`.

## Preflight and working tree

The preflight checks that:

- the tree is clean (untracked files count);
- `git`, `gh`, `grep` and `sed` are present, and `bash` is 3.2 (the macOS one) or newer;
- `gh` is authenticated (`gh auth status`);
- `git fetch --prune origin` works.

`jq` is not required: the script uses the `-q` option of `gh`.

The starting branch (or commit, if detached) is restored on every exit: success, failure, `--dry-run` and Ctrl-C. Two cases differ:

- If the starting branch is a release branch that was just deleted, the script ends detached at `origin/main`.
- If the tree is dirty at that point, the script stays where it is, says so and discards nothing.

After the tag is pushed, the local and remote release branches are deleted, since the repository does not delete branches on merge. This is best effort: a failure only warns. On any other exit they are kept.

## Versions and tags

- The version on `origin/main` is the `Current Version` of `README.md`, read as `scripts/bump_version.sh` reads it.
- `major` gives `X+1.0.0`, `minor` gives `X.Y+1.0` and `patch` gives `X.Y.Z+1`.
- Tags are plain `X.Y.Z`, with no prefix. They are read from the remote (`git ls-remote --tags origin`), not from local tags. Tags not shaped `X.Y.Z` are ignored.
- Versions are compared number by number, without `sort -V`.
- The tag is lightweight, like the existing ones, and only its own ref is pushed.
- The remote tag is checked again right before pushing.
- A tag already on the right commit is not created or moved. A local one there (an earlier push failed) is pushed.
- A tag, local or remote, on another commit stops the script. Tags are never moved.

## Commit, PR and summary

- The commit message, the PR title and the squash subject are `Bump version to X.Y.Z`, the existing convention. The squash subject gets `(#N)`.
- The PR body states the version, the previous tag and that `scripts/release.sh` opened it.
- `summary.sh` builds and parses the release branch name, builds the commit and PR texts, and prints the summary shown before each confirmation: version, previous tag, commits since that tag, PR URL and the SHA about to be merged or tagged.

## The version bump

`scripts/bump_version.sh` writes the version into:

| File | What it writes |
| --- | --- |
| `README.md` | `Current Version` (the version) and `Next Release` (the version with its patch plus one) |
| `docs/guides/tent/README.md` | `Minimum version` |
| `Makefile` | `VERSION?=` |
| `source/composer.json` | `"version"` |

It accepts an optional `X.Y.Z` argument. Without it, it increments the patch of the `Current Version` in `README.md`. The release script always passes an explicit version, so running the bump twice is harmless. The changes this design needs in the script are in [testing-and-repo-changes.md](testing-and-repo-changes.md).

## The repository rules on `main`

The design in #426 says `main` has no branch protection. That is only partly what the repository does: there is no classic branch protection rule, but an active ruleset on the default branch requires a pull request, allows only squash merges, requires linear history and forbids deletion and force pushes. It requires no approval and no status check, so GitHub still lets a PR be merged before CI passes. The script must check CI itself.

## Script structure

```text
scripts/
  release.sh          # sources the parts and runs main, nothing else
  release/
    args.sh  preflight.sh  summary.sh  branch.sh  pr.sh  checks.sh
    merge.sh  main_ci.sh  tags.sh  resume.sh
  bump_version.sh     # existing
```

- One concern per file, split past roughly 150 to 200 lines.
- Each part has a header naming the globals and functions it uses.
- `checks.sh` makes no `gh` call: it classifies lines of text.
- `summary.sh` parses the release branch name with a strict pattern, as the name is untrusted input.
- Everything is sourced before the first `git checkout`, so switching branches cannot change the code being run.
- The entry point ends with `{ main "$@"; exit; }`.
- The scripts use `set -euo pipefail`.
