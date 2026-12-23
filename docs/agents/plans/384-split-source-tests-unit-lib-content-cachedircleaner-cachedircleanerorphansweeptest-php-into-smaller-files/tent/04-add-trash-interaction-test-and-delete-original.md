# Add CacheDirCleanerOrphanSweepTrashInteractionTest and delete the original

Create `source/tests/unit/lib/content/CacheDirCleaner/CacheDirCleanerOrphanSweepTrashInteractionTest.php`, namespace `Tent\Tests\Content\CacheDirCleaner` unchanged, covering interaction with the trash folder during/after sweeping. Move these methods verbatim out of `CacheDirCleanerOrphanSweepTest.php`, including the `noOpTargetProvider` data provider used by one of them:

- `testSweepDoesNotCreateTheTrash`
- `testSweepsAfterDeletingTheTarget`
- `testSweepsAfterTheInPlaceFallback`
- `testSweepsWhenTheCallHasNothingToDelete` (+ `noOpTargetProvider`)

Duplicate `setUp()`/`tearDown()` and the `NOW`/`OLD`/`OTHER_OLD` constants as in the original. Duplicate only the private helpers these methods use: `cleaner()` (with its `$onClaim` closure parameter, since one of these methods passes one), `plantEntry()`, `trashEntries()`, `captureLogs()`, `sweptLine()`.

Once this file is in place, all 18 original test methods now live in one of the four new sibling files — delete `CacheDirCleanerOrphanSweepTest.php`, since it is now fully superseded, completing the split.

## Files to Change

- `source/tests/unit/lib/content/CacheDirCleaner/CacheDirCleanerOrphanSweepTrashInteractionTest.php` — new file, 4 test methods + 1 data provider moved from the original, with their own `setUp()`/`tearDown()`/constants/helpers.
- `source/tests/unit/lib/content/CacheDirCleaner/CacheDirCleanerOrphanSweepTest.php` — deleted, now fully superseded by the four new sibling files.
