# Extract Race test group

Create `CacheDirCleanerRenameRaceTest.php` in the same `CacheDirCleaner/` folder, namespace `Tent\Tests\Content\CacheDirCleaner`. Move the concurrent writers/races-during-rename scenarios out of `CacheDirCleanerRenameTest.php` verbatim: `testLostRaceIsSilentAndDoesNotWalk`, `testWriterRecreatingTargetAfterRenameIsLeftUntouched`. Copy the shared `setUp()`/`tearDown()` fixture and the `use` statements these methods need. Leave the originals in place in `CacheDirCleanerRenameTest.php` for now (removed in step 05).

## Files to Change

- `source/tests/unit/lib/content/CacheDirCleaner/CacheDirCleanerRenameRaceTest.php` — new file holding the 2 Race test methods, fixture, and required `use` statements
