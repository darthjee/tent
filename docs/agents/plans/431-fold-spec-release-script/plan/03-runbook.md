# Complete the runbook
Compare `docs/agents/releasing.md` with the spec's usage, exit code and recovery content and with the code. Add only what is missing, without repeating what it says. Candidates to check: confirmations treat no input as "no"; `major`, `minor` and `patch` semantics; a PR merged outside the script stops with `5`. Link to `architecture/release-script.md`.

The runbook is a destination of the fold map, so it needs the provenance footer even if little changes: put it at the end of the sections that carry the folded usage, exit codes and resuming content.

Relies on: [release-flow.md](../../../specs/release-script/release-flow.md#command-line), [ci-and-recovery.md](../../../specs/release-script/ci-and-recovery.md#exit-codes)

## Files to Change
- `docs/agents/releasing.md` — missing details, a link and the provenance footers.
