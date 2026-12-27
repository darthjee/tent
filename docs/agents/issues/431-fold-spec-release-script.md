# Issue: Fold spec: release script

**Spec hub:** [docs/agents/specs/release-script/specs.md](docs/agents/specs/release-script/specs.md)

## Description
This is the fold issue for the spec of #426. It moves the spec's durable content into `docs/agents` and removes the spec. The spec hub is the path in this issue's `**Spec hub:**` pointer.

The implementation issues of the split (#435, #436, #437 and #438) are all merged.

## Problem
The spec of the release script is temporary, and the script is now merged. Its durable content is not yet settled in the permanent docs:

- `docs/agents/architecture/release-script.md`, named in the `## Fold map`, does not exist yet.
- `docs/agents/releasing.md` already exists, written during the implementation. It has no provenance footer.
- The shipped code differs from the spec in places. For example, `scripts/release/` also has `ci_wait.sh` and `flow.sh`, and a local release branch with commits outside the merged PR head is kept, not deleted.

## Expected Behavior
- `spec_fold_check` passes before the edits, and `spec_fold_check --verify` passes on the PR.
- Every destination in the `## Fold map` carries its provenance footer.
- The permanent docs describe the release script as it was merged. Where the code differs from the spec, the code wins.
- No spec file and no `docs/agents/specs.md` row for the hub remain.

## Solution
Follow the fold step order in `spec-pipeline.md#fold` (arcanum docs):

1. Run the `spec_fold_check` preflight before editing anything. Do not proceed while it refuses.
2. Write each destination named in the hub's `## Fold map`, with its provenance footer ``> Folded from spec `<hub path>` by #431.``. Fold the final state, in present tense, never pasted verbatim:
   - `docs/agents/architecture/release-script.md` (new): script structure, internals, CI waiting, testing, CI job and tag filters, and the repository rules on `main`.
   - `docs/agents/releasing.md` (existing): complete it with any usage, exit code or recovery detail it lacks, without duplicating what it already says.
3. Link the new architecture doc from `docs/agents/architecture.md`.
4. Remove the spec files (the topic directory) and the hub's row from `docs/agents/specs.md`, last.

The fold PR also closes #426, the origin issue of the spec, as the fold is the last item of its split. Its description carries both `Closes #431` and `Closes #426`.

Never rewrite historical issues. A re-run with the same map changes nothing and never duplicates folded content or a footer.

The documentation belongs to the `architect` agent.
