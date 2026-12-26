# Testing and repository changes

Part of the [release script spec](specs.md). The script itself is described in [release-flow.md](release-flow.md) and [ci-and-recovery.md](ci-and-recovery.md).

## Testing

A shell test script runs `release.sh` against a stubbed `gh` and a local bare repository as `origin`, and feeds sample input to the check classification in `checks.sh`. There is no `shellcheck` job.

### Compose service and CircleCI job

| Where | Name | Image |
| --- | --- | --- |
| `docker-compose.yml` service | `scripts_tests` | `darthjee/dev_tent-base:0.1.0` |
| `.circleci/config.yml` job | `scripts_test` | `darthjee/circleci_tent-base:0.0.1` |

- Both images are already used by the repository and have `bash`, `git` and GNU `sed`. No new image is built. `darthjee/scripts` is rejected: it has neither `bash` nor `git`.
- The service mounts the repository read-only, has no dependencies and runs with `network_mode: none`, which enforces the "no network" rule. Run it with `docker compose run --rm scripts_tests`.
- The job uses a plain `checkout` and the `all_tags` filters. It is added to the `all_checks` anchor and to the two explicit `requires` lists of the `release-digest-tent-test-*` jobs, so the release jobs require it.

Today `docker-compose.yml` has no service and `.circleci/config.yml` has no job that runs shell script tests.

### Layout

```text
scripts/tests/
  release_test.sh        # entry point: runs every scenario, non-zero on any failure
  release/
    stubs/gh             # stubbed gh
    stubs/sleep          # returns at once
    ...                  # fixture, assertions and scenarios, one concern per file
```

- Each scenario builds a temporary repository holding a copy of `scripts/` and the files the bump writes, with a local bare repository as `origin`. It uses its own `HOME` and git identity, and never touches the real checkout.
- The stubbed `gh` is driven by per-scenario fixture files. On a merge it makes a real squash commit on the bare `origin`, so the merge commit is an ancestor of `origin/main`.
- The stub returns already filtered lines, so the `-q` expressions are not covered by the tests. They are checked by hand.
- The script measures timeouts by counting its poll intervals, not by wall clock, so the stubbed `sleep` covers them. No test-only environment variable is added to the script.
- Confirmations read standard input, so scenarios answer them by piping.

### Scenarios

- Arguments: no argument, `--help`, bad argument, version not higher than the tags.
- Preflight: dirty tree (including an untracked file), and the starting branch restored on exit.
- Happy path: bump, PR, merge, tag, release branches deleted.
- `--dry-run` stops after the local commit; a leftover release branch then stops the next run.
- Confirmation declined before the merge and before the tag.
- PR wait: CI failed, conflicts, moved head, closed or draft PR, `test-and-release` never registered, 10 consecutive query failures.
- CI failed on `main`.
- Start-up order: already released, open PR resumed, open PR for another version, merged but untagged (green, red, explicit higher version).
- Tag on another commit; rejected tag push; nothing to bump.
- `checks.sh` classification: every row of the table, the required check and the `Codacy*` exclusion.
- `bump_version.sh`: a missing pattern or file writes nothing; a second run with the same version succeeds.

### Limits

- The tests use no credentials and no network. No new secret is added to CI.
- The tests run on Linux with `bash` 5, while the script runs on the host, possibly with macOS `bash` 3.2 and BSD `sed`. This gap is accepted: the scripts avoid features newer than `bash` 3.2, and the runbook tells the maintainer to run `--dry-run` on the host after changing them. No macOS CI job is added.

## Changes to existing files

### `scripts/bump_version.sh`

The files it writes are listed in [release-flow.md](release-flow.md#the-version-bump). Its arguments do not change. The only behavior change is that it fails where it used to skip silently.

- It must run on both macOS and Linux. Today every edit uses `sed -i ''`, the macOS form, which fails with GNU `sed`. Each edit goes through `sed` into a temporary file, and the content is copied back, which keeps file modes and works with GNU and BSD `sed`.
- It must check every file before writing any. Today it writes the files one by one with no check, and a pattern that matches nothing is silently skipped. It checks that all four files exist and that each of its five patterns matches before writing any, and exits non-zero naming every one that fails. A line that already holds the value counts as a match.

### `.gitignore`

Ignore `frontend/dist/`. Today it is not ignored, so once the setup wizard is built it shows as untracked and fails the clean-tree check.

`dev/frontend/dist/` differs: files in it are tracked, so this entry does not apply to it. Building `dev/frontend/` can change those files, because asset names carry a content hash. `docker compose up` does not, as the dev server writes no build. Neither the preflight nor `.gitignore` changes for this: the tree really is dirty. The runbook says to commit or discard those files before releasing.

### `.circleci/config.yml`

Release jobs must run only on `X.Y.Z` tags. Today the `release_filters` anchor matches any tag (`/.*/`) and ignores all branches. It is used by `build-and-release-package`, the `release-digest-*` and `release-merge-*` jobs and `update-description`. The tag filter in that anchor becomes `/^[0-9]+\.[0-9]+\.[0-9]+$/`. All existing tags match.

Tag pipelines must still run the checks before publishing. Today the check jobs run on every branch and tag (the `all_tags` anchor), and the release jobs require them. The check jobs keep running on every tag.

The new `scripts_test` job is described in [Testing](#compose-service-and-circleci-job).

## Documentation

- A release runbook, `docs/agents/releasing.md`, linked from `AGENTS.md`, covering usage, exit codes, resuming and the manual release. It also says to:
  - commit or discard changes to `dev/frontend/dist/` before releasing;
  - run `--dry-run` on the host after changing the release scripts.
- `AGENTS.md` records that `scripts/release.sh` runs on the host, as an exception to its Docker-only rule, and lists the `scripts_tests` command under `## Commands`.
- `docs/agents/dev-app/ci.md` documents the `scripts_test` job.

The runbook and the other documentation changes come with the implementation.

## Ownership

| Agent | Files |
| --- | --- |
| `infra` | `scripts/release.sh`, `scripts/release/`, `scripts/tests/`, `scripts/bump_version.sh`, `docker-compose.yml`, `.circleci/config.yml` |
| `architect` | `.gitignore`, `AGENTS.md`, `docs/agents/releasing.md`, `docs/agents/dev-app/ci.md` |
