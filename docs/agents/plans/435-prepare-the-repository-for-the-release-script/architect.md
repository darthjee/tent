# architect Plan: Prepare the repository for the release script

Main plan: [plan.md](plan.md)

## Shared contracts

None.

Spec: [Release script](docs/agents/specs/release-script/specs.md)

Spec revision: `sha256:df0b64a3b744865beb25c4b5169f56234f45dd84b1ccf9fc55517242f5ef4674`

The spec wins on technical detail; the issue on scope.

## Implementation Steps

### Step 1 — Ignore the setup wizard build
Add `frontend/dist/` to `.gitignore`, so a built wizard does not fail the release script's clean-tree check. Do not add `dev/frontend/dist/`: its files are tracked.

Relies on: [testing-and-repo-changes.md](../../specs/release-script/testing-and-repo-changes.md#gitignore)

## Files to Change
- `.gitignore` — ignore `frontend/dist/`.
