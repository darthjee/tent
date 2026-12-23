# Tent Plan: Split source/tests/unit/lib/models/FileCache/FileCacheOverlongPathTest.php into smaller files

Main plan: [plan.md](plan.md)

## Implementation Steps

### Step 1 — Create the three sibling test files

Split `FileCacheOverlongPathTest.php`'s 11 test methods into three new sibling files in `source/tests/unit/lib/models/FileCache/`, namespace unchanged (`Tent\Tests\Models\FileCache`). Each new file is a full, independent `TestCase` with its own duplicated `setUp`/`tearDown`/`assertPostConditions` fixture (`parentDir`, `cacheDir`, `logger`, `catcher`) — this repo's established split convention, no shared base class (see e.g. `FileCacheMiddlewareProcessRequestBasicsTest.php`). Copy every test method, data provider and helper verbatim into whichever new file(s) use it — no logic, assertion or data-provider changes (per the issue's "Out of scope"):

- `FileCacheOverlongPathMissBehaviorTest.php` — `testOverlongEntryIsNeverAHit`, `testStoreLeavesTheTreeUnchanged`, `testRemoveDoesNothing`, `testEntryPlantedAtTheTargetIsNeitherServedNorRemoved`, `testUnsafeAndOverlongPathIsOnlyReportedAsUnsafe`. Needs: `overlongCaseProvider`, `plantableCaseProvider`, `buildOverlongCache`, `buildCache`, `buildResponse`, `listTree`, `pathWithLongestDerivedFile`, and both constants `TEMPORARY_SUFFIX_LENGTH`/`LONGEST_PATH` (used inside `pathWithLongestDerivedFile`/`buildOverlongCache`).
- `FileCacheOverlongPathBoundaryTest.php` — `testSegmentOf255BytesIsStored`, `testDerivedPathOfTheLongestLengthIsStored`, `testHashOf224CharactersIsStored`. Needs: `assertStoredAndReadBack`, `buildCache`, `buildResponse`, `pathWithLongestDerivedFile`, and both constants.
- `FileCacheOverlongPathLoggingTest.php` — `testLogsASingleWarning`, `testLoggedPathIsTruncated`, `testLoggedMethodIsTruncated`. Needs: `overlongCaseProvider` (used by `testLogsASingleWarning`), `buildOverlongCache`, `buildCache`, `pathWithLongestDerivedFile`, and both constants.

`buildOverlongCache` and `pathWithLongestDerivedFile` each end up duplicated into two or more of the new files, since more than one group calls them — this is expected, not a sign the split is wrong.

### Step 2 — Remove the original file and verify

Delete `FileCacheOverlongPathTest.php`. Run the test suite and confirm the same total number of tests and assertions pass as before the split (11 test methods across the three new files, same data-provider case counts as the original `overlongCaseProvider`/`plantableCaseProvider`).

## Files to Change

- `source/tests/unit/lib/models/FileCache/FileCacheOverlongPathMissBehaviorTest.php` — new.
- `source/tests/unit/lib/models/FileCache/FileCacheOverlongPathBoundaryTest.php` — new.
- `source/tests/unit/lib/models/FileCache/FileCacheOverlongPathLoggingTest.php` — new.
- `source/tests/unit/lib/models/FileCache/FileCacheOverlongPathTest.php` — delete.

## CI Checks

- `source`: `docker compose run --rm tent_tests composer tests:unit` (CI job: `unit_test` in `.circleci/config.yml`, which runs the broader `composer coverage` over all of `tests/`)

## Notes

- No shared base class is introduced; each new file duplicates its own fixture, matching this repo's existing split convention.
- `testUnsafeAndOverlongPathIsOnlyReportedAsUnsafe` is grouped under miss-behavior (per the issue) even though it reports "unsafe path" rather than "path too long" — it still asserts the entry is never served and is silently bypassed, same as the other miss-behavior tests.
