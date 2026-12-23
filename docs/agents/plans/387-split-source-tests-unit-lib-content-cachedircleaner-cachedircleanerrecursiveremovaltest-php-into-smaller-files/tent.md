# Tent Plan: Split source/tests/unit/lib/content/CacheDirCleaner/CacheDirCleanerRecursiveRemovalTest.php into smaller files

Main plan: [plan.md](plan.md)

## Steps

- [01 — Extract Basics test group](tent/01-extract-basics-test-group.md)
- [02 — Extract Race test group](tent/02-extract-race-test-group.md)
- [03 — Extract SymlinkSafety test group](tent/03-extract-symlink-safety-test-group.md)
- [04 — Remove the original file](tent/04-remove-original-file.md)

## CI Checks

- `source/tests/unit/lib/content/CacheDirCleaner`: `vendor/bin/phpunit tests/unit/lib/content/CacheDirCleaner` (CI job: `unit_test`)

## Notes

- Namespace stays `Tent\Tests\Content\CacheDirCleaner` in every new file; keep the `require_once __DIR__ . '/../../../../support/loader.php';` line and the existing `use` statements, copied verbatim into each sibling file (trim unused ones per file, since each group only uses a subset of the original's imports).
- Each sibling file gets its own copy of the shared `setUp()`/`tearDown()` fixture (temp dirs, `Logger::setInstance`) exactly as the original defines it — no shared base class is introduced, matching the pattern already used for the sibling `CacheDirCleanerRenameTest.php` / `CacheDirCleanerOrphanSweepTest.php` splits from sibling issues of Epic #377.
- The Race group's six methods are the only ones that use the private `racingCleaner()` helper, the trash-related assertion helpers (`assertTrashEntry()`, `assertTrashIsEmpty()`, `assertClearedWithSingleRootWarning()`), and the `SafeRemover`/`RemovalResult` anonymous-subclass pattern; copy those helpers only into the Race file.
- `clearedLine()` is used by both the Race and SymlinkSafety groups; copy it into both files. `assertTrashIsEmpty()` is also used by the SymlinkSafety group's `testSymlinkInsideTreeIsRemovedAndTargetUntouched`; copy it there too.
- Run `composer tests:unit` (or the scoped `vendor/bin/phpunit` command above) before starting and after each extraction step to confirm the same number of tests/assertions pass throughout, per the issue's testing strategy.
- Out of scope, per the issue: no change to test logic, assertions, or data providers — this is a pure move.
