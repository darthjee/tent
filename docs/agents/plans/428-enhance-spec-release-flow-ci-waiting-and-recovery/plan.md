# Plan: Enhance spec: release flow, CI waiting and recovery

Issue: [428-enhance-spec-release-flow-ci-waiting-and-recovery.md](../../issues/428-enhance-spec-release-flow-ci-waiting-and-recovery.md)

## Overview
Write the decisions of the issue's `## Solution` into the two parts of the release script spec, and remove the open points they answer. Documentation only; `architect` scope.

## Context
The decisions were taken in the issue and are the source for this edit. The issue records what CircleCI was observed to report.

Spec: [Release script](docs/agents/specs/release-script/specs.md)
Spec revision: `sha256:5734b13f5d5b12e65bde8b96e0b997797cf6fe498a0c11fc32a5b0b5041c28fd`
The spec wins on technical detail; the issue on scope.

## Implementation Steps

### Step 1 — Refine the release flow
Fold the issue's "Preflight and working tree", "Versions and tags" and "Commit, PR and summary" decisions into the existing sections (command line, flow, script structure), adding `##` sections where needed. Remove "## Open points".
Relies on: [release-flow.md](../../specs/release-script/release-flow.md)

### Step 2 — Refine CI waiting and recovery
Fold in "What CircleCI reports", "Check classification", "Waiting, retries and timeouts", "Exit codes" (including the new code `6`) and "Start-up order and half-finished states". Replace the current "Stopping" and "Resuming" text where the decisions change it, including the manual tag command. Remove "## Open points".
Relies on: [ci-and-recovery.md](../../specs/release-script/ci-and-recovery.md)

## Files to Change
- `docs/agents/specs/release-script/release-flow.md` — step 1.
- `docs/agents/specs/release-script/ci-and-recovery.md` — step 2.

## Notes
- The `## Fold map` maps both parts as whole files, so its rows do not change.
- The hub's `Status` and the index row stay `Drafting` while #429 is open; if #429 has closed by then, set both to `Ready`.
- The "Alternatives rejected" and "For #429" sections of the issue need no edit in `testing-and-repo-changes.md`, which belongs to #429.
