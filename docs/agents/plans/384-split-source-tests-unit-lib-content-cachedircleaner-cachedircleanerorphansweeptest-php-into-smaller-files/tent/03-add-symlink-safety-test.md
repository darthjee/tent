# Add CacheDirCleanerOrphanSweepSymlinkSafetyTest

Create `source/tests/unit/lib/content/CacheDirCleaner/CacheDirCleanerOrphanSweepSymlinkSafetyTest.php`, namespace `Tent\Tests\Content\CacheDirCleaner` unchanged, covering symlink handling while sweeping. Move these methods verbatim out of `CacheDirCleanerOrphanSweepTest.php`:

- `testUnlinksTopLevelLinkWithoutFollowingIt`
- `testDoesNotFollowLinksNestedInAnOrphan`
- `testRemovesOrphanWhichIsAPlainFile`
- `testDoesNotSweepThroughASymlinkedTrash`

Duplicate `setUp()`/`tearDown()` and the `NOW`/`OLD`/`OTHER_OLD` constants as in the original (`outsideDir` setup, used by several of these methods, is already part of `setUp()`). Duplicate only the private helpers these methods use: `cleaner()`, `plantEntry()`, `trashEntries()`, `captureLogs()`, `sweptLine()`.

## Files to Change

- `source/tests/unit/lib/content/CacheDirCleaner/CacheDirCleanerOrphanSweepSymlinkSafetyTest.php` — new file, 4 test methods moved from the original, with their own `setUp()`/`tearDown()`/constants/helpers.
