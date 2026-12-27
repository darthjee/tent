# infra Plan: Prepare the repository for the release script

Main plan: [plan.md](plan.md)

## Shared contracts

None. `.gitignore` is handled by `architect`.

Spec: [Release script](docs/agents/specs/release-script/specs.md)

Spec revision: `sha256:df0b64a3b744865beb25c4b5169f56234f45dd84b1ccf9fc55517242f5ef4674`

The spec wins on technical detail; the issue on scope.

## Steps

- [01 — Harden the version bump](infra/01-harden-bump-version.md)
- [02 — Add the script tests and Compose service](infra/02-add-script-tests.md)
- [03 — Update CircleCI](infra/03-update-circleci.md)

## CI Checks
- `scripts/`: `docker compose run --rm scripts_tests` (CI job: `scripts_test`, added by step 03)
- `.circleci/config.yml`: `circleci config validate`

## Notes
- The tests run with `bash` 5 and GNU `sed`. Also run `scripts/bump_version.sh` once on a copy of the repository on the macOS host (`bash` 3.2, BSD `sed`).
- The tag filter is only exercised by the next tag.
- `scripts/release.sh`, `scripts/release/`, the stubs and the documentation belong to later issues.
