# Testing and repository changes

Part of the [release script spec](specs.md). The script itself is described in [release-flow.md](release-flow.md) and [ci-and-recovery.md](ci-and-recovery.md).

## Testing

- A shell test script with a stubbed `gh` and a local bare repository as `origin`, plus sample input for the check classification in `checks.sh`.
- No scenario touches the network.
- The tests run in Docker through a new Compose service, and in a new CircleCI job that the release jobs require. Today `docker-compose.yml` has no service and `.circleci/config.yml` has no job that runs shell script tests.

## Changes to existing files

### `scripts/bump_version.sh`

- It must run on both macOS and Linux. Today every edit uses `sed -i ''`, the macOS form, which fails with GNU `sed`.
- It must check every file before writing any. Today it writes the files one by one with no check, and a pattern that matches nothing is silently skipped.

The files it writes are listed in [release-flow.md](release-flow.md).

### `.gitignore`

Ignore `frontend/dist/`. Today it is not ignored, so once the setup wizard is built it shows as untracked and fails the clean-tree check.

`dev/frontend/dist/` differs: files in it are tracked, so this entry does not apply to it.

### `.circleci/config.yml`

Release jobs must run only on `X.Y.Z` tags. Today the `release_filters` anchor matches any tag (`/.*/`) and ignores all branches. It is used by `build-and-release-package`, the `release-digest-*` and `release-merge-*` jobs and `update-description`. All existing tags already match `X.Y.Z`.

Tag pipelines must still run the checks before publishing. Today the check jobs run on every branch and tag (the `all_tags` anchor), and the release jobs require them.

## Documentation

- A release runbook, `docs/agents/releasing.md`, linked from `AGENTS.md`, covering usage, exit codes, resuming and the manual release.
- `AGENTS.md` records that `scripts/release.sh` runs on the host, as an exception to its Docker-only rule.

The runbook and the `AGENTS.md` changes come with the implementation.

## Open points

- Which image the new Compose service and the new CircleCI job use.
- Which agent owns each new and changed file.
- The path and name of the test script.
- The names of the new Compose service and CircleCI job.
- Whether building `dev/frontend/` can change the tracked files in `dev/frontend/dist/` and so fail the clean-tree check.
