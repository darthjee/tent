# Extract Race test group

Create `CacheDirCleanerRecursiveRemovalRaceTest.php` in the same `CacheDirCleaner/` folder, namespace `Tent\Tests\Content\CacheDirCleaner`. Move the concurrent-removal-mid-walk scenarios out of `CacheDirCleanerRecursiveRemovalTest.php` verbatim: `testToleratesFileRemovedBetweenIterationAndUnlink`, `testToleratesSubdirectoryRemovedMidWalk`, `testRestartsWalkAndRemovesUnreachedSiblingsAfterMidWalkRace`, `testLogsSingleWarningWhenWalkFailsOnEveryAttempt`, `testSilentWhenTrashEntryRemovedByConcurrentWriterMidWalk`, `testRealFileFailureLeavesRootAndLogsOnlyHelperWarnings`. Copy the shared `setUp()`/`tearDown()` fixture, the `use` statements these methods need (including `Tent\Utils\RemovalResult` and `Tent\Utils\SafeRemover` for the anonymous-subclass remover tests), and the private helpers these methods use: `buildTree()`, `captureLogs()`, `clearedLine()`, `racingCleaner()`, `assertTrashEntry()`, `assertTrashIsEmpty()`, `assertClearedWithSingleRootWarning()`. Leave the originals in place in `CacheDirCleanerRecursiveRemovalTest.php` for now (removed in step 04).

## Files to Change

- `source/tests/unit/lib/content/CacheDirCleaner/CacheDirCleanerRecursiveRemovalRaceTest.php` — new file holding the 6 Race test methods, fixture, and required `use` statements/helpers
