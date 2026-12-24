# Tent Plan: Implement first-run configuration: backend

Main plan: [plan.md](plan.md)

Spec: [First-run configuration flow for Tent](docs/agents/specs/first-run-configuration-flow-for-tent/specs.md)
Spec revision: `sha256:066c4f5d95e92ff1fda6a2a2171c1b72082b1b807f5537369b6a21ee3c4b86d7`
The spec wins on technical detail; the issue on scope.

## Steps

- [01 — Lock detection and backward-compat backfill](tent/01-lock-detection-and-backfill.md)
- [02 — Configuration storage format and loader](tent/02-configuration-storage-and-loader.md)
- [03 — Wire index.php's bootstrap](tent/03-wire-index-bootstrap.md)
- [04 — Setup API endpoints and the concurrency contract](tent/04-setup-api-endpoints.md)
- [05 — Tests](tent/05-tests.md)

## CI Checks

- `source`: `composer coverage` (CI job: `unit_test`)
- `source`: `composer lint` (CI job: `checks`)

## Notes

- The companion frontend implementation issue (#416) depends on the two endpoints this plan adds; it registers its own static-asset rules after them in the same unconfigured branch, so no ordering constraint is needed in this repo beyond "merge this one first."
- `source/tests/integration/` does not exist on disk yet, though `docs/agents/architecture/source-layout.md` already documents it as the intended location and `composer.json`'s `tests:integration` script already points at it — Step 05 is this repo's first use of that folder.
