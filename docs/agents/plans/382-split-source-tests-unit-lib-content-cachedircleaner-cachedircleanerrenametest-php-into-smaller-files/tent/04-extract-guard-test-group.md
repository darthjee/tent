# Extract Guard test group

Create `CacheDirCleanerRenameGuardTest.php` in the same `CacheDirCleaner/` folder, namespace `Tent\Tests\Content\CacheDirCleaner`. Move the reserved/unsafe custom-target rejection scenarios out of `CacheDirCleanerRenameTest.php` verbatim: `testReservedCustomTargetIsIgnored`, `testReservedCustomTargetWithDotSegmentsIsRefusedAsUnsafe`, `testReservedCollectionAndEntityTargetsAreIgnored`. These are data-provider-backed tests — move each method's `#[DataProvider(...)]`/`dataProvider` annotation and its corresponding data-provider method together with the test method, unchanged. Copy the shared `setUp()`/`tearDown()` fixture and the `use` statements these methods need. Leave the originals in place in `CacheDirCleanerRenameTest.php` for now (removed in step 05).

## Files to Change

- `source/tests/unit/lib/content/CacheDirCleaner/CacheDirCleanerRenameGuardTest.php` — new file holding the 3 Guard test methods, their data providers, fixture, and required `use` statements
