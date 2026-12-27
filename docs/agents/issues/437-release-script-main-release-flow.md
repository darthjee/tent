# Release script: main release flow

**Spec hub:** [docs/agents/specs/release-script/specs.md](docs/agents/specs/release-script/specs.md)

## Description

This is the main path of the release: from a ready `main` to a pushed tag.

This issue implements part of the spec for #430. The spec hub is the path in this issue's `**Spec hub:**` pointer. The hub is the technical source of truth: where it and this issue disagree on technical detail, the hub wins.

**Implements:** [Command line](docs/agents/specs/release-script/release-flow.md#command-line), [Flow](docs/agents/specs/release-script/release-flow.md#flow), [Preflight and working tree](docs/agents/specs/release-script/release-flow.md#preflight-and-working-tree), [Versions and tags](docs/agents/specs/release-script/release-flow.md#versions-and-tags), [Commit, PR and summary](docs/agents/specs/release-script/release-flow.md#commit-pr-and-summary), [Script structure](docs/agents/specs/release-script/release-flow.md#script-structure)

## Expected Behavior

- With no arguments the script only prints the usage.
- A release against the stubbed `gh` bumps, opens the PR, merges, tags and deletes the release branches.
- `--dry-run` stops after the local commit.
- The starting branch is restored as the spec describes.
- The scripts tests pass.

## Solution

- Add `scripts/release.sh` and its parts under `scripts/release/`: arguments, preflight, summary, branch, bump, PR, merge, tag and branch cleanup.
- Use the CI waits on the PR and on `main`.
- Add the scenarios for arguments, preflight, the happy path, `--dry-run`, declined confirmations, PR and `main` CI stops, tag conflicts and nothing to bump.
- Do not use the script for a real release until the resume issue is done.
- Agent: `infra`.

- Carry the `**Implements:**` links above to the hub sections this issue implements.

These fill the points the hub leaves open. The hub still wins on any conflict.

### Scope boundaries

- This issue does not add `resume.sh`, the start-up order or the runbook. Until that issue lands:
  - an existing release branch of the requested version, local or remote, stops the script with `1` before anything is created, with a short reason only (no `git branch -D` / `--delete` commands);
  - `--dry-run` has no state-only report;
  - a merged but untagged release is not detected.
- No code guard blocks a real run before the resume issue is done. It stays a working rule.
- `scripts/release/summary.sh` both builds and parses the release branch name, even though the parser is first used by the resume issue.
- The existing CI wait parts (`checks.sh`, `ci_wait.sh`, `main_ci.sh` and `wait_for_pr_checks` in `pr.sh`) are reused; `pr.sh` gains the PR creation.
- `main` lives in a new `scripts/release/flow.sh`, so `release.sh` only sources the parts and runs `main`.

### Alternative solutions

- **Working directory:** the script `cd`s to the root of its own repository, so it works from any directory and `gh` resolves the right repository.
- **Tag creation:** `git tag --no-sign`, so a local `tag.gpgSign` or `tag.forceSignAnnotated` setting cannot turn the lightweight tag into a signed one or open an editor.
- **Release branch:** created with `--no-track`.
- **PR number:** parsed from the URL printed by `gh pr create` (`--base main --head <branch>`). The watched SHA is the local head after the bump commit.
- **Squash merge:** subject `Bump version to X.Y.Z (#N)` with an empty body, as in earlier bump commits.
- **Tag pipeline:** after pushing the tag, the script prints the CircleCI pipelines URL of `darthjee/tent`.

### Edge cases

- **No arguments:** prints the usage and exits `0`, like `--help`.
- **Arguments:** flags may come in any order, and `--help` wins over everything else. An unknown flag, a missing or second version, a `v` prefix or a leading zero exits `2`.
- **Version comparison:** base 10 is forced, so a tag part such as `08` cannot break the arithmetic.
- **Confirmations:** only `y` or `yes`, in any case, confirms. Anything else, including end of input, exits `6`.
- **Preflight failures:** exit `1`.
- **No earlier tag:** the summary says there is none and lists no commits. If the previous tag's commit is not available locally, the summary warns instead of failing.
- **Failed `gh pr merge`:** if the PR state is `MERGED`, continue. Otherwise exit `5`. If the state cannot be read either, exit `1`.
- **Failed tag push:** exit `1`, keeping the local tag and printing the push command.
- **Remote tag already on the merge commit:** nothing is pushed, the release branches are cleaned up and the script exits `0`. An annotated tag is compared by the commit it points to.
- **Nothing to bump:** exit `1` as the hub says. The release branch is kept, like on any other failure.
- **Ctrl-C:** the starting branch is restored and the exit code stays `130`.

### Backward compatibility

- `scripts/bump_version.sh` and the existing CI wait functions keep their behavior.
- No documentation changes here; they come with the resume issue.

### Testing strategy

- Extend the existing fixture and stubbed `gh` under `scripts/tests/release/` with `pr create`, `pr merge` (a real squash commit on the bare `origin`) and the PR reads of the main flow.
- Tag conflicts are simulated by creating the tag on the remote while the run is in progress, from the stub.
- The restore cases that only a resumed release can reach are tested with the resume issue.

### Performance and security

- Nothing beyond the hub: no credentials in the script or the tests, the branch name is treated as untrusted input, and tags are never moved.

## Dependencies

Blocked by: Release script: CI check classification and waiting.
