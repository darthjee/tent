# PR and main waits

`scripts/release/pr.sh` (only the wait; #437 adds opening the PR):

- `wait_for_pr_checks <pr> <sha>` calls `poll_until_settled` with a guard.
- The guard runs `gh pr view <pr> --json state,isDraft,headRefOid,mergeable -q '[.state, .isDraft, .headRefOid, .mergeable] | @tsv'` and, in this order:
  - `MERGED`: stop `5`, saying it was merged outside the script;
  - `CLOSED` or draft: stop `5`;
  - head other than `<sha>`: stop `5`, saying to run again;
  - `CONFLICTING`: stop `4`;
  - green allowed only when `MERGEABLE`.

`scripts/release/main_ci.sh`:

- `read_merge_commit <pr>`: `query_once gh pr view <pr> --json mergeCommit -q '.mergeCommit.oid // empty'`, then `query_once` a `git fetch origin` (it prints nothing on success, so treat it by exit status only), then `git merge-base --is-ancestor <sha> origin/main`. Prints the SHA; returns `1` on any failure.
- `wait_for_main_checks <sha>`: `poll_until_settled <sha>` with no guard.

Since `git fetch` is silent, give `query_once` a way to accept empty output (for example a separate `retry_once` that it builds on), rather than a fake output.

Relies on: [Waiting, retries and timeouts](../../../specs/release-script/ci-and-recovery.md#waiting-retries-and-timeouts), [Script structure](../../../specs/release-script/release-flow.md#script-structure)

## Files to Change
- `scripts/release/pr.sh` — new PR wait
- `scripts/release/main_ci.sh` — new merge commit read and `main` wait
- `scripts/release/ci_wait.sh` — retry helper for silent commands
