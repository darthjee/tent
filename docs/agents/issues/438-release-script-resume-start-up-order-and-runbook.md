**Spec hub:** [docs/agents/specs/release-script/specs.md](docs/agents/specs/release-script/specs.md)

## Context

A release can stop half way. The script must recognise what an earlier run left, and the maintainer needs a runbook.

The main release flow (#437) is in place. Today a second run does not recognise earlier state: `check_version` rejects any version not higher than the tags, and `check_no_release_branch` only reports that a branch exists.

This issue implements part of the spec for #430. The spec hub is the path in this issue's `**Spec hub:**` pointer. The hub is the technical source of truth: where it and this issue disagree on technical detail, the hub wins.

**Implements:** [Stopping](docs/agents/specs/release-script/ci-and-recovery.md#stopping), [Start-up order](docs/agents/specs/release-script/ci-and-recovery.md#start-up-order), [Other stops](docs/agents/specs/release-script/ci-and-recovery.md#other-stops), [Documentation](docs/agents/specs/release-script/testing-and-repo-changes.md#documentation)

## What to do

- Add `scripts/release/resume.sh`: already released, merged but not tagged, open release PR and leftover release branch, in the order of the spec.
- Add the start-up order scenarios.
- Write `docs/agents/releasing.md`, link it from `AGENTS.md`, record there the Docker-only exception and the `scripts_tests` command, and document the `scripts_test` job in `docs/agents/dev-app/ci.md`.
- Agents: `infra`, and `architect` for the documentation.
- Carry the `**Implements:**` links above to the hub sections this issue implements.

Out of scope: automatic resume of a merged but untagged release, deleting leftover branches on behalf of the maintainer, and folding the spec into `docs/agents/architecture/release-script.md`.

## Solution

### Where resume fits

- The state checks run after the preflight and after reading the remote tags and resolving the version, and before the "higher than every tag" rule and the creation of the branch. `check_version` is split accordingly.
- "The requested version" is the resolved one, so `patch`, `minor` and `major` can resume an open PR, as `origin/main` still holds the old version.
- The starting branch is remembered on the resume path too.
- `release_through_pr` is split so that a fresh run and a resumed one share the PR wait, confirmation, merge and tag steps. A resumed run takes the watched SHA from the PR head.

### Finding release PRs

- Only PRs with base `main`, from this repository, whose branch matches the strict pattern count.
- The `isCrossRepository` and branch name filters are done in shell, not in `-q`, so the stubbed tests cover them.
- "Already released" looks the PR up by its exact head branch (`gh pr list --head`), so old releases are still found. The highest merged release is taken from the last 200 merged PRs.
- An empty list is a valid answer. A failed query gets 3 attempts and then stops with `1`; it is never read as "no PR".

### Start-up order details

- **Already released:** applies to an explicit `X.Y.Z` that has a tag. It exits `0` only when the tag is on the merge commit of its release PR. Otherwise, including when there is no release PR (versions released before this script), it exits `1`. This changes the current `2` for an existing tag, so the "version not higher than the tags" scenario is updated.
- **Merged, not tagged:** as in the hub. The CI of the merge commit is checked once; a failed query counts as not green, so no tag command is printed. If a local tag already exists on that commit (failed tag push), only the push command is printed; if it is on another commit, the script says so and prints no command. The exit code is `1`.
- **Open release PR:** an open release PR for any other version stops with `1` and lists its URL, even if one for the requested version also exists. Resuming still requires the version to be higher than every tag (exit `2`), so a stale PR cannot publish a lower version.
- **Leftover branch:** the message prints the `git branch -D` and `git push origin --delete` commands that apply, both when the branch is local and remote.
- **`--dry-run`:** with an open PR for the requested version, it reports that a run would resume it and exits `0`. The other stops keep their message and exit code. An explicit higher version over an untagged release warns and continues the dry run.

### Safe cleanup after resuming

- If the starting branch is the release branch, the script ends detached at `origin/main` and the branch can be deleted.
- A local release branch with commits that are not in the merged PR head is kept, with a warning.
- A missing local release branch (resume from another clone) produces no warning.

### Testing

- The `gh` stub answers `pr list` (open, merged, merged by head), with empty lists by default.
- Scenarios: already released; tag on another commit; tag with no release PR; open PR resumed (by `X.Y.Z` and by `patch`, with no new bump or PR); open PR for another version; stale PR below a tag; fork PR ignored; merged but untagged (green, red, query failure, explicit higher version, existing local tag); leftover branch (local, remote, both); `--dry-run` on each state; failed list query; resume started on the release branch; local branch ahead of the PR head.

### Runbook (`docs/agents/releasing.md`)

- Requirements (host `git`, authenticated `gh`, `bash` 3.2), usage and options.
- Exit codes.
- Resuming: what each stop leaves and what to do, including a merged but untagged release. Note that releasing a higher version by hand, without a release PR, keeps `patch`, `minor` and `major` stopping until an explicit higher `X.Y.Z` is released with the script.
- Manual release: bump, PR, wait for CI, squash merge, wait for CI on `main`, tag and push.
- Commit or discard changes to `dev/frontend/dist/` before releasing, and run `--dry-run` on the host after changing the release scripts.

## Acceptance criteria

- An open release PR for the requested version resumes at the PR wait, without bumping again.
- A merged but untagged release stops, or is skipped, as the spec describes.
- An already released version exits `0` and changes nothing.
- Unpushed commits on a local release branch are never deleted.
- The runbook covers usage, exit codes, resuming and the manual release.
- The scripts tests pass (`docker compose run --rm scripts_tests`).

## Dependencies

Blocked by: Release script: main release flow (#437).
