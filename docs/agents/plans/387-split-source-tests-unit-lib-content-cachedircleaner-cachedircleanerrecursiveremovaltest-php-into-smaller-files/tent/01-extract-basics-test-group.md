# Extract Basics test group

Create `CacheDirCleanerRecursiveRemovalBasicsTest.php` in the same `CacheDirCleaner/` folder, namespace `Tent\Tests\Content\CacheDirCleaner`. Move the normal-removal and already-gone-target scenarios out of `CacheDirCleanerRecursiveRemovalTest.php` verbatim (no logic/assertion changes): `testDeletingDirThatNoLongerExistsIsSilentNoOp`, `testRefusesPathOutsideCacheLocation`, `testResolvedPathThatIsAFileIsLeftUntouched`. Copy the shared `setUp()`/`tearDown()` fixture and only the `use` statements and private helpers (`buildTree()`, `captureLogs()`) these three methods need. Leave the originals in place in `CacheDirCleanerRecursiveRemovalTest.php` for now (removed in step 04) so the suite stays green between steps.

## Files to Change

- `source/tests/unit/lib/content/CacheDirCleaner/CacheDirCleanerRecursiveRemovalBasicsTest.php` — new file holding the 3 Basics test methods, fixture, and required `use` statements/helpers
