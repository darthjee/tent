# Issue: Enhance spec: release testing and repository changes

**Spec hub:** [docs/agents/specs/release-script/specs.md](docs/agents/specs/release-script/specs.md)

## Description
The repository has no shell test setup, and the script relies on changes outside itself.

This issue refines the spec for #426. The spec hub is the path in this issue's `**Spec hub:**` pointer. Read the hub first; it is the source of truth.

## Problem
The `testing-and-repo-changes.md` part still has open points: the images, the service and job names, the test layout, agent ownership, and whether building `dev/frontend/` can fail the clean-tree check.

## Expected Behavior
- The named parts are refined and consistent with the rest of the hub.
- The `## Fold map` still covers every part and section.
- The hub's `Status` is `Ready` only once the last enhancement has closed.

## Solution
- Refine the part or parts named below, in place, in the hub's directory:

  - `testing-and-repo-changes.md`: the stubs and scenarios, the Compose service and CircleCI job, making `scripts/bump_version.sh` portable and check-before-write, ignoring `frontend/dist/`, limiting releases to `X.Y.Z` tags, the runbook and the Docker-only exception in `AGENTS.md`, and which agent owns each piece.

- Keep the hub's `## Fold map` in step with the changes: every part or section keeps a destination, or `drop`.
- If this is the enhancement that closes last, set the hub's `Status` to `Ready`. Leave it `Drafting` otherwise.

### Dependencies
The spec generation issue of #426.

### Decisions

These settle the open points of `testing-and-repo-changes.md`. The part's `## Open points` section is removed once they are written into it.

### Scope boundaries

- Only the spec changes in this issue (the hub, its parts and the specs index). The script, tests, CI, `AGENTS.md` and the runbook come with the implementation.
- No `shellcheck` job: it is not part of #426.

### Images, service and job names

| Where | Name | Image |
| --- | --- | --- |
| `docker-compose.yml` service | `scripts_tests` | `darthjee/dev_tent-base:0.1.0` |
| `.circleci/config.yml` job | `scripts_test` | `darthjee/circleci_tent-base:0.0.1` |

- Both images are already used by the repository and have `bash`, `git` and GNU `sed`. No new image is built. `darthjee/scripts` is rejected: it has neither `bash` nor `git`.
- The service mounts the repository read-only, has no dependencies and runs with `network_mode: none`, which enforces the "no network" rule. Run it with `docker compose run --rm scripts_tests`.
- The job uses a plain `checkout` and the `all_tags` filters. It is added to the `all_checks` anchor and to the two explicit `requires` lists of the `release-digest-tent-test-*` jobs.

### Test layout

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

### Edge cases

- `scripts/bump_version.sh` checks that all four files exist and that each of its five patterns matches before writing any. It exits non-zero naming every one that fails. A line that already holds the value counts as a match.
- Portability: edit through `sed` into a temporary file and copy the content back, instead of `sed -i`. This keeps file modes and works with GNU and BSD `sed`.
- `dev/frontend/dist/`: building `dev/frontend/` can change its tracked files, because asset names carry a content hash. `docker compose up` does not (the dev server writes no build). No change to the preflight or `.gitignore`: the tree really is dirty. The runbook says to commit or discard those files before releasing.

### Backward compatibility

- Tag filter: `/^[0-9]+\.[0-9]+\.[0-9]+$/` in the `release_filters` anchor. All existing tags match. The check jobs keep running on every tag.
- `bump_version.sh` keeps its arguments. The only behavior change is that it now fails where it used to skip silently.

### macOS coverage

The tests run on Linux with `bash` 5, while the script runs on the host, possibly with macOS `bash` 3.2 and BSD `sed`. This gap is accepted: the scripts avoid features newer than `bash` 3.2, and the runbook tells the maintainer to run `--dry-run` on the host after changing them. No macOS CI job is added.

### Security

The tests use no credentials and no network. No new secret is added to CI.

### Agent ownership

| Agent | Files |
| --- | --- |
| `infra` | `scripts/release.sh`, `scripts/release/`, `scripts/tests/`, `scripts/bump_version.sh`, `docker-compose.yml`, `.circleci/config.yml` |
| `architect` | `.gitignore`, `AGENTS.md`, `docs/agents/releasing.md`, `docs/agents/dev-app/ci.md` |

- `AGENTS.md` also lists the `scripts_tests` command under `## Commands`, and `docs/agents/dev-app/ci.md` documents the `scripts_test` job.

### Hub status

#428 is closed, so this is the last enhancement: set the hub's `Status` and its row in `docs/agents/specs.md` to `Ready`.
