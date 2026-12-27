# Resume an open release PR

Refactor `flow.sh`:

- Split `check_version` into reading tags and resolving the version (`RELEASE_VERSION`, `PREVIOUS_TAG`) and a separate "higher than every tag" check (exit `2`).
- Call `remember_start` before the state checks, so the resume path restores the starting branch too.
- `release_through_pr` only waits, confirms and merges for a given head; `open_release_pr` moves to the fresh path.

Add `scripts/release/resume.sh`:

- A PR list function over `gh pr list --base main --state <state> --json number,url,headRefName,headRefOid,isCrossRepository,mergeCommit`, printed with `@tsv`. Print `-` for a missing merge commit, since `read` collapses consecutive tabs.
- `--limit 100` for open PRs. Capture the output and print it only on success, wrapped in `retry_once`, so a retried attempt never leaves partial lines. An empty list is valid; a failed query stops with `1` (do not use `query_once`).
- Filter in shell: drop `isCrossRepository` = `true` and names rejected by `parse_release_branch`.
- Any open release PR for another version: stop `1` and list the URLs, even if the requested one is open too.
- Same version: run the higher-than-tags check (exit `2`); with `--dry-run`, report and exit `0`; otherwise set `PR_URL`, `PR_NUMBER` and `RELEASE_BRANCH`, then wait on `headRefOid`, merge and tag with no bump and no new PR.

Order in `main`: open PR, then higher-than-tags, then leftover branch.

Stub: answer `pr list` from `open_prs`, `merged_prs` and, with `--head`, `head_prs`, all empty by default.

Scenarios: resumed by `X.Y.Z` and by `patch` (no `pr create`); another version; fork PR ignored; non-matching branch ignored; stale PR below a tag; `--dry-run`; failed list query; resume with no local release branch.

Relies on: [Start-up order](../../../specs/release-script/ci-and-recovery.md#start-up-order), [Waiting, retries and timeouts](../../../specs/release-script/ci-and-recovery.md#waiting-retries-and-timeouts).

## Files to Change
- `scripts/release/resume.sh` — new
- `scripts/release.sh` — source it
- `scripts/release/flow.sh` — split and ordering
- `scripts/tests/release/stubs/gh`, `scripts/tests/release/` — stub and scenarios
