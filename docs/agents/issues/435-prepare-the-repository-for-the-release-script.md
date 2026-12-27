# Issue: Prepare the repository for the release script

**Spec hub:** [docs/agents/specs/release-script/specs.md](docs/agents/specs/release-script/specs.md)

## Description

The release script needs a repository that is safe to release from, and a place to run its shell tests.

This issue implements part of the spec for #430. The spec hub is the path in this issue's `**Spec hub:**` pointer. The hub is the technical source of truth: where it and this issue disagree on technical detail, the hub wins.

**Implements:** [Testing](docs/agents/specs/release-script/testing-and-repo-changes.md#testing), [Changes to existing files](docs/agents/specs/release-script/testing-and-repo-changes.md#changes-to-existing-files), [The version bump](docs/agents/specs/release-script/release-flow.md#the-version-bump)

## Dependencies

None. This is the first implementation issue.

## Expected Behavior

- `docker compose run --rm scripts_tests` passes, with no network and a read-only repository.
- A missing file or pattern makes `bump_version.sh` write nothing and name every failure.
- A second run with the same version succeeds.
- Release jobs run only on `X.Y.Z` tags, and require `scripts_test`.

## Solution

- Make `scripts/bump_version.sh` work with GNU and BSD `sed`, and check all files and patterns before writing any.
- Ignore `frontend/dist/` in `.gitignore`.
- Limit the `release_filters` tag filter in `.circleci/config.yml` to `X.Y.Z` tags.
- Add the `scripts_tests` Compose service and the `scripts_test` CircleCI job, required by the release jobs.
- Add `scripts/tests/release_test.sh` with the `bump_version.sh` scenarios.
- Agents: `infra`, and `architect` for `.gitignore`.

## Implementation decisions

### `scripts/bump_version.sh`

- Run all checks (four files, five patterns) before anything else, including reading the current version when no argument is given. Today that read would exit silently under `set -euo pipefail` if the `README.md` pattern were missing.
- Each check uses `grep` with the same expression as the matching `sed` edit.
- Produce every edited copy in a temporary directory first, and copy the contents back only after all `sed` runs succeed. Temporary files are removed on exit.
- The accepted arguments and the written values do not change.
- The script keeps working with `bash` 3.2: collecting the failed checks must not expand an empty array under `set -u`.

### Tests

- `scripts/tests/release_test.sh` is only the entry point. The fixture, the assertions and the `bump_version.sh` scenarios go in `scripts/tests/release/`, one concern per file, so the later issues only add files and scenarios. The `gh` and `sleep` stubs come with them.
- Scenarios: happy path with an explicit version and with no argument; a missing file; a missing pattern; several failures named together; nothing written on any failure; a second run with the same version.
- Each scenario works on a copy in a temporary directory, so it runs with the repository mounted read-only.

### Compose service and CircleCI job

- `scripts_tests` mounts the repository read-only, uses it as the working directory, has no dependencies and no `env_file`, uses `network_mode: none` and runs `bash scripts/tests/release_test.sh`.
- `scripts_test` does a plain `checkout` and runs the same command, with the `all_tags` filters. It is added to the `all_checks` anchor and to the two explicit `requires` lists of the `release-digest-tent-test-*` jobs.

### Manual verification

Not covered by the automated tests:

- Run `scripts/bump_version.sh` on a copy of the repository on macOS (BSD `sed`, `bash` 3.2).
- Validate the CircleCI configuration with `circleci config validate`. The tag filter itself is only exercised by the next tag.

## Out of scope

- `scripts/release.sh` and `scripts/release/` (the next implementation issues).
- `AGENTS.md`, `docs/agents/releasing.md` and `docs/agents/dev-app/ci.md`: the resume and runbook issue documents the `scripts_tests` command and the `scripts_test` job.
- `dev/frontend/dist/`, whose files are tracked.
