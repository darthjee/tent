# Tent Plan: Split source/tests/unit/lib/content/CacheDirCleaner/CacheDirCleanerRenameTest.php into smaller files

Main plan: [plan.md](plan.md)

## Steps

- [01 — Extract Basics test group](tent/01-extract-basics-test-group.md)
- [02 — Extract Race test group](tent/02-extract-race-test-group.md)
- [03 — Extract Fallback test group](tent/03-extract-fallback-test-group.md)
- [04 — Extract Guard test group](tent/04-extract-guard-test-group.md)
- [05 — Remove the original file](tent/05-remove-original-file.md)

## CI Checks

- `source/tests/unit/lib/content/CacheDirCleaner`: `vendor/bin/phpunit tests/unit/lib/content/CacheDirCleaner` (CI job: `unit_test`)

## Notes

- Namespace stays `Tent\Tests\Content\CacheDirCleaner` in every new file; keep the `require_once __DIR__ . '/../../../../support/loader.php';` line and the existing `use` statements, copied verbatim into each sibling file (trim unused ones per file if any end up unused).
- Each sibling file gets its own copy of the shared `setUp()`/`tearDown()` fixture (temp dirs, `Logger::setInstance`) exactly as the original defines it — no shared base class is introduced, matching the pattern already used for the sibling `CacheDirCleanerOrphanSweepTest.php` / `CacheDirCleanerRecursiveRemovalTest.php` splits from sibling issues of Epic #377.
- Run `composer tests:unit` (or the scoped `vendor/bin/phpunit` command above) before starting and after each extraction step to confirm the same number of tests/assertions pass throughout, per the issue's testing strategy.
- Out of scope, per the issue: no change to test logic, assertions, or data providers — this is a pure move.
