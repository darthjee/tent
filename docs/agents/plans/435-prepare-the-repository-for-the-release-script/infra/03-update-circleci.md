# Update CircleCI

In `.circleci/config.yml`:

- Add the `scripts_test` job: image `darthjee/circleci_tent-base:0.0.1`, a plain `checkout`, then `bash scripts/tests/release_test.sh`.
- Add it to the `test-and-release` workflow with `filters: *all_tags`.
- Add it to the `all_checks` anchor and to the explicit `requires` lists of both `release-digest-tent-test-*` jobs.
- In the `release_filters` anchor only, change the tag filter to `/^[0-9]+\.[0-9]+\.[0-9]+$/`. Keep `all_tags` and the branch ignore as they are.

Relies on: [testing-and-repo-changes.md](../../../specs/release-script/testing-and-repo-changes.md#circleciconfigyml)

## Files to Change
- `.circleci/config.yml` — new job, `requires` updates, release tag filter.
