# Plan: Prepare the repository for the release script

Issue: [435-prepare-the-repository-for-the-release-script.md](../../issues/435-prepare-the-repository-for-the-release-script.md)

## Overview
Make the repository safe to release from and give shell tests a place to run: a safer `bump_version.sh`, `X.Y.Z`-only release tags, a `scripts_tests` Compose service with a matching CircleCI job, and `frontend/dist/` ignored.

Spec: [Release script](docs/agents/specs/release-script/specs.md)

Spec revision: `sha256:df0b64a3b744865beb25c4b5169f56234f45dd84b1ccf9fc55517242f5ef4674`

The spec wins on technical detail; the issue on scope.

## Agents involved

- [infra](infra.md)
- [architect](architect.md)

## Shared contracts

The two agents touch separate files and share no interface. `architect` only edits `.gitignore`.
