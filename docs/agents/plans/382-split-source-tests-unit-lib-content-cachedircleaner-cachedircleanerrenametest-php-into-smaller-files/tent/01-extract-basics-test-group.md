# Extract Basics test group

Create `CacheDirCleanerRenameBasicsTest.php` in the same `CacheDirCleaner/` folder, namespace `Tent\Tests\Content\CacheDirCleaner`. Move the happy-path move-to-trash scenarios out of `CacheDirCleanerRenameTest.php` verbatim (no logic/assertion changes): `testMovesTargetIntoTrashAndDeletesIt`, `testNamesTrashEntryAfterTheCurrentTime`, `testCustomTargetIsInvalidatedThroughTheTrash`, `testReusesExistingTrashFolder`, `testDeeperTrashNameIsCleanedNormally`. Copy the shared `setUp()`/`tearDown()` fixture and the `use` statements these methods need. Leave the originals in place in `CacheDirCleanerRenameTest.php` for now (removed in step 05) so the suite stays green between steps.

## Files to Change

- `source/tests/unit/lib/content/CacheDirCleaner/CacheDirCleanerRenameBasicsTest.php` — new file holding the 5 Basics test methods, fixture, and required `use` statements
