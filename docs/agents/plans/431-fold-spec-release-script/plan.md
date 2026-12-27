# Plan: Fold spec: release script

Issue: [431-fold-spec-release-script.md](../../issues/431-fold-spec-release-script.md)

## Overview
Move the durable content of the release script spec into `docs/agents`, describing the script as it was merged, then remove the spec and its index row. Documentation only, carried out by the `architect`.

## Context
The implementation issues (#435 to #438) are merged. `docs/agents/releasing.md` was written with them; `docs/agents/architecture/release-script.md` does not exist yet. The fold PR closes both #431 and #426.

Spec: [Release script](docs/agents/specs/release-script/specs.md)
Spec revision: `sha256:b0cd67d3815e2e8748017a2b07b3f7fff9436df3af274696df8dda1fcd9c4d52`
The spec wins on technical detail; the issue on scope.

## Steps

- [01 — Run the preflight](plan/01-preflight.md)
- [02 — Write the architecture doc](plan/02-architecture-doc.md)
- [03 — Complete the runbook](plan/03-runbook.md)
- [04 — Remove the spec and verify](plan/04-remove-spec.md)

## Notes
- The PR description must carry both `Closes #431` and `Closes #426`, each on its own line. Check it after the PR is opened or marked ready, and add `Closes #426` if it is missing.
- For folded content, the merged code wins over the spec (the fold rule in `spec-pipeline.md#fold`).
- Footer line, alone on its line, at the end of each destination section that received content: ``> Folded from spec `docs/agents/specs/release-script/specs.md` by #431.``
- Never rewrite historical issues or plans. A re-run must not duplicate content or footers.
