# Queries and poll loop

Add `scripts/release/ci_wait.sh`.

- Constants: poll interval 30 s, 90 intervals (45 minutes), 20 intervals for the missing required check (10 minutes), 10 consecutive failures, 3 one-off attempts 10 s apart.
- `query_once <command...>`: runs a one-off query up to 3 times, 10 s apart. A non-zero exit or empty output is a failed attempt. Prints the output, returns `1` when all attempts fail.
- `commit_checks <sha>`: runs both queries and prints the lines; returns non-zero if either fails, printing nothing.
  - `gh api --paginate "repos/{owner}/{repo}/commits/<sha>/check-runs?per_page=100" -q '.check_runs[] | ["check:" + .app.slug, (if .status == "completed" then .conclusion else "pending" end), .name] | @tsv'`
  - `gh api --paginate "repos/{owner}/{repo}/commits/<sha>/status?per_page=100" -q '.statuses[] | ["status", .state, .context] | @tsv'`
- `poll_until_settled <sha> [guard]`: the loop. Elapsed time is the number of intervals slept, never the clock.
  - The optional guard runs first on each poll. It returns non-zero for a failed query. Otherwise it sets `CI_STOP_CODE` (empty to go on) and `CI_GREEN_ALLOWED`.
  - A failed guard or `commit_checks` increments the failure count and is never classified; 10 in a row return `1`. A successful poll resets it.
  - A guard stop code is returned before the checks are queried.
  - `red` returns `3`; `green` with green allowed returns `0`; `missing` after 20 intervals returns `5`; after 90 intervals anything unsettled returns `5`.
- Return codes, never `exit`. Reasons go to stderr, with the failed names on `red`. Progress is printed to stderr only when the verdict or pending names change.
- Handle every error explicitly: `set -e` is off inside a function called from a condition. Capture each `gh` output in its own assignment (declared separately from `local`) so its exit status is kept.

Relies on: [Waiting for CI](../../../specs/release-script/ci-and-recovery.md#waiting-for-ci), [Waiting, retries and timeouts](../../../specs/release-script/ci-and-recovery.md#waiting-retries-and-timeouts), [Exit codes](../../../specs/release-script/ci-and-recovery.md#exit-codes)

## Files to Change
- `scripts/release/ci_wait.sh` — new queries, retries and poll loop
