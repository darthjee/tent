# Already released and merged but untagged

Add both checks to `resume.sh`, running before the open PR check, in this order.

**Already released** (explicit `X.Y.Z` with a remote tag): look the PR up with `--head release/project-X.Y.Z --state merged`. Tag on its merge commit: say so and exit `0`. Anything else, including no PR: exit `1`, naming the tag's commit.

**Merged, not tagged:** take the highest version among merged release PRs (`--limit 200`, same filters). If it has no remote tag:

- explicit higher version: warn that the older one is skipped and continue;
- otherwise (same or lower, `major`, `minor`, `patch`): check its CI once with `commit_checks` (in `retry_once`) and `classify_checks`, then exit `1`.
  - Green, no local tag: print `git fetch origin && git tag X.Y.Z <sha> && git push --no-follow-tags origin refs/tags/X.Y.Z`.
  - Green, local tag on `<sha>`: print only the push command.
  - Green, local tag elsewhere: say so, no command.
  - Not green or query failed: print the state and both ways out (re-run CI, or release a higher explicit version), no tag command.

`--dry-run` changes none of these messages or codes.

Update `scenario_release_version_not_higher_than_the_tags`: `9.10.0` has a tag and no release PR, so it now exits `1`.

Scenarios: already released; tag on another commit; tag with no PR; untagged green, red, query failure, explicit higher version, local tag on the commit and elsewhere, `--dry-run`; rejected tag push followed by a second run.

Relies on: [Start-up order](../../../specs/release-script/ci-and-recovery.md#start-up-order), [Merged, not tagged](../../../specs/release-script/ci-and-recovery.md#merged-not-tagged), [Exit codes](../../../specs/release-script/ci-and-recovery.md#exit-codes).

## Files to Change
- `scripts/release/resume.sh` — both checks (split the file if it passes about 200 lines)
- `scripts/release/flow.sh` — call order
- `scripts/tests/release/` — scenarios, updated version scenario
