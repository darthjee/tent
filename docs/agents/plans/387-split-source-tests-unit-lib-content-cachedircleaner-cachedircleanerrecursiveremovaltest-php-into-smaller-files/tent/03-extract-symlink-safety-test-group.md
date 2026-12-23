# Extract SymlinkSafety test group

Create `CacheDirCleanerRecursiveRemovalSymlinkSafetyTest.php` in the same `CacheDirCleaner/` folder, namespace `Tent\Tests\Content\CacheDirCleaner`. Move the symlink-handling-during-removal scenarios out of `CacheDirCleanerRecursiveRemovalTest.php` verbatim: `testSymlinkInsideTreeIsRemovedAndTargetUntouched`, `testSymlinkedRootIsUnlinkedAndTargetUntouched`. Copy the shared `setUp()`/`tearDown()` fixture and the `use` statements these methods need, plus the private helpers they use: `buildTree()`, `captureLogs()`, `clearedLine()`, `assertTrashIsEmpty()`. Leave the originals in place in `CacheDirCleanerRecursiveRemovalTest.php` for now (removed in step 04).

## Files to Change

- `source/tests/unit/lib/content/CacheDirCleaner/CacheDirCleanerRecursiveRemovalSymlinkSafetyTest.php` — new file holding the 2 SymlinkSafety test methods, fixture, and required `use` statements/helpers
