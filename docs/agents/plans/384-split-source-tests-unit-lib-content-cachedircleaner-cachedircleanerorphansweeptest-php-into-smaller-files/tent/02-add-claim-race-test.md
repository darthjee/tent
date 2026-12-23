# Add CacheDirCleanerOrphanSweepClaimRaceTest

Create `source/tests/unit/lib/content/CacheDirCleaner/CacheDirCleanerOrphanSweepClaimRaceTest.php`, namespace `Tent\Tests\Content\CacheDirCleaner` unchanged, covering claiming an orphan under concurrent sweepers. Move these methods verbatim out of `CacheDirCleanerOrphanSweepTest.php`:

- `testClaimsOrphanUnderAFreshEntryName`
- `testOrphanClaimedByAnotherSweeperIsSilent`
- `testTriesNextOrphanAfterLosingAClaim`
- `testClaimFailureIsLoggedAndStopsTheSweep`

Duplicate `setUp()`/`tearDown()` and the `NOW`/`OLD`/`OTHER_OLD` constants as in the original. Duplicate only the private helpers these methods use: `cleaner()` (with its `$onClaim` closure parameter, since several of these methods pass one), `plantEntry()`, `trashEntries()`, `captureLogs()`, `sweptLine()`.

## Files to Change

- `source/tests/unit/lib/content/CacheDirCleaner/CacheDirCleanerOrphanSweepClaimRaceTest.php` — new file, 4 test methods moved from the original, with their own `setUp()`/`tearDown()`/constants/helpers.
