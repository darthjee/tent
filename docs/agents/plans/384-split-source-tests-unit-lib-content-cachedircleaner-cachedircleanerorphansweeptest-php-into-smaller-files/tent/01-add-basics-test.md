# Add CacheDirCleanerOrphanSweepBasicsTest

Create `source/tests/unit/lib/content/CacheDirCleaner/CacheDirCleanerOrphanSweepBasicsTest.php`, namespace `Tent\Tests\Content\CacheDirCleaner` unchanged, covering which orphans get swept and when. Move these methods verbatim out of `CacheDirCleanerOrphanSweepTest.php`, including the `youngTimestampProvider` data provider used by one of them:

- `testSweepsOrphanOlderThanTheGracePeriod`
- `testSweepsOrphanExactlyAsOldAsTheGracePeriod`
- `testLeavesYoungEntriesAlone` (+ `youngTimestampProvider`)
- `testSweepsOnlyOneOrphanPerCall`
- `testLeavesForeignNamesAlone`
- `testKeepsTheTrashFolder`

Duplicate `setUp()`/`tearDown()` and the `NOW`/`OLD`/`OTHER_OLD` constants as in the original. Duplicate only the private helpers these methods use: `cleaner()`, `plantEntry()`, `trashEntries()`, `captureLogs()`, `sweptLine()`.

## Files to Change

- `source/tests/unit/lib/content/CacheDirCleaner/CacheDirCleanerOrphanSweepBasicsTest.php` — new file, 6 test methods + 1 data provider moved from the original, with their own `setUp()`/`tearDown()`/constants/helpers.
