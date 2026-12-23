# Extract Fallback test group

Create `CacheDirCleanerRenameFallbackTest.php` in the same `CacheDirCleaner/` folder, namespace `Tent\Tests\Content\CacheDirCleaner`. Move the in-place-deletion-fallback scenarios out of `CacheDirCleanerRenameTest.php` verbatim: `testRenameFailureLogsReasonAndDeletesInPlace`, `testRenameFailureWithoutErrorMessageStillFallsBack`, `testRenameThrowingIsNotPropagated`, `testNoDebugLineWhenRootVanishesDuringInPlaceDeletion`, `testTrashOccupiedByRegularFileFallsBackAndKeepsTheFile`, `testSymlinkedTrashFallsBackAndLeavesLinkTargetUntouched`, `testUnusableTrashIsSilentWhenTargetDoesNotExist`, `testMissingCacheLocationIsSilentAndNotCreated`. Copy the shared `setUp()`/`tearDown()` fixture and the `use` statements these methods need. Leave the originals in place in `CacheDirCleanerRenameTest.php` for now (removed in step 05).

## Files to Change

- `source/tests/unit/lib/content/CacheDirCleaner/CacheDirCleanerRenameFallbackTest.php` — new file holding the 8 Fallback test methods, fixture, and required `use` statements
