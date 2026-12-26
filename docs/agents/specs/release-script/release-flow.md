# Release flow

Part of the [release script spec](specs.md).

## Command line

```text
scripts/release.sh <X.Y.Z|major|minor|patch> [--yes] [--dry-run] [--help]
```

- With no arguments the script only prints the usage. Nothing is ever released by default.
- `major`, `minor` and `patch` count from the version on `origin/main`.
- The resulting version must be higher than every existing tag. Tags are plain `X.Y.Z`, with no prefix.
- `--dry-run` stops after the local commit: no push, PR, merge or tag.
- `--yes` skips the confirmations, including the one before the tag, which publishes. The help text says so.

The script runs on the host, as it needs the maintainer's `git` and `gh` credentials.

## Flow

1. **Preflight:** the tree is clean (untracked files count), the required tools are present and `git fetch --prune origin` works.
2. **Branch:** `release/project-X.Y.Z`, created from `origin/main`.
3. **Bump and commit:** run `scripts/bump_version.sh` with the explicit version and commit. Stop if there is nothing to change.
4. **PR:** push the branch and open the pull request with `gh`.
5. **Wait for CI on the PR.** See [ci-and-recovery.md](ci-and-recovery.md).
6. **Confirm and squash merge,** with `--match-head-commit` set to the head commit seen green.
7. **Wait for CI on the merge commit** in `main`, since it is a new commit that was never tested.
8. **Confirm and tag** the PR's merge commit, read from GitHub. Push the tag explicitly, with `--no-follow-tags`.

The script ends once the tag is pushed and prints where to follow the tag pipeline. It does not wait for that pipeline.

Confirmations treat no input as "no".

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
- `summary.sh` builds the release branch name and parses it with a strict pattern, as the name is untrusted input.
- Everything is sourced before the first `git checkout`, so switching branches cannot change the code being run.
- The entry point ends with `{ main "$@"; exit; }`.
- The scripts use `set -euo pipefail`.

## Open points

- Which tools the preflight requires, beyond `git` and `gh`.
- Which branch the working tree is left on when the script ends, on success, failure and `--dry-run`.
- The commit message and the PR title and body.
- The content of `summary.sh` beyond building and parsing the branch name.
