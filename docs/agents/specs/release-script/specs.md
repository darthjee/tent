# Release script

- **Status:** Implementing
- **Origin:** #426
- **Folded by:** #431

## Goal

Releasing Tent is mostly manual. `scripts/bump_version.sh` writes the version into the repository; the pull request, the merge, the wait for CI and the tag are done by hand. On a tag, CircleCI creates the GitHub release with the source package and pushes the Docker images.

The manual steps are easy to get wrong: tagging a commit CI never ran on, or moving on before CI finished. GitHub's "mergeable" proves nothing about CI, because `main` requires no status check. The CircleCI release filters match any tag, so a stray tag publishes images.

The goal is one command, `scripts/release.sh`, that takes the repository from "`main` is ready" to "the tag is pushed":

```text
bump version -> release branch -> PR -> wait for CI -> squash merge
             -> wait for CI on main -> tag -> CI publishes
```

## Scope

In:

- `scripts/release.sh` and its parts under `scripts/release/`.
- Waiting for CI, exit codes, stopping and resuming.
- Stubbed tests, run through a new Compose service and a new CircleCI job.
- Changes to `scripts/bump_version.sh`, `.gitignore` and the CircleCI tag filters.
- A release runbook and the matching `AGENTS.md` changes.

Out:

- Client packages, registry waits and target flags: Tent has a single artifact.
- Automatic resume of a merged but untagged release.
- Branch protection settings.
- The base image versioning (`BASE_VERSION`).

## Decisions

- The script never deploys or publishes by itself. It pushes the tag and CI does the rest, so publishing credentials stay in CI.
- It runs on the host, with the maintainer's `git` and `gh` credentials.
- It waits for CI twice: on the PR, and again on the merge commit in `main`.
- Failures stop the script, with no automatic recovery. An open release PR can be resumed by running the script again.
- Tags are never moved.
- The design follows the release script of another of the maintainer's projects, without the parts Tent does not need. Everything required to implement it is in this spec.

## Parts

- [release-flow.md](release-flow.md): command line, preflight, branch, bump, PR, merge, tag, script structure.
- [ci-and-recovery.md](ci-and-recovery.md): waiting for CI, exit codes, stopping and resuming.
- [testing-and-repo-changes.md](testing-and-repo-changes.md): stubbed tests, Compose service and CircleCI job, changes to existing files, runbook and `AGENTS.md`.

## Fold map

| Part / section | Destination |
| --- | --- |
| hub: Goal, Scope, Decisions | `drop` (covered by the parts) |
| `release-flow.md` | `docs/agents/releasing.md` (usage) and `docs/agents/architecture/release-script.md` (internals) |
| `ci-and-recovery.md` | `docs/agents/releasing.md` (exit codes, recovery) and `docs/agents/architecture/release-script.md` (CI waiting) |
| `testing-and-repo-changes.md` | `docs/agents/architecture/release-script.md` |
