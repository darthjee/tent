# Tent Plan: Split source/tests/unit/lib/content/CacheDirCleaner/CacheDirCleanerOrphanSweepTest.php into smaller files

Main plan: [plan.md](plan.md)

## Context

`source/tests/unit/lib/content/CacheDirCleaner/CacheDirCleanerOrphanSweepTest.php` is 383 lines long, over the 300-line threshold set in Epic #377. Sibling files `CacheDirCleanerRenameBasicsTest.php`/`...RenameFallbackTest.php`/`...RenameGuardTest.php`/`...RenameRaceTest.php` already show the established split pattern for this folder: each new file duplicates the class's `setUp()`/`tearDown()`/fixture constants and only the private helper methods its own tests actually call, keeps the namespace unchanged, and the originally covered scenarios are preserved exactly (no logic/assertion/data-provider changes).

## Steps

- [01 — Add CacheDirCleanerOrphanSweepBasicsTest](tent/01-add-basics-test.md)
- [02 — Add CacheDirCleanerOrphanSweepClaimRaceTest](tent/02-add-claim-race-test.md)
- [03 — Add CacheDirCleanerOrphanSweepSymlinkSafetyTest](tent/03-add-symlink-safety-test.md)
- [04 — Add CacheDirCleanerOrphanSweepTrashInteractionTest and delete the original](tent/04-add-trash-interaction-test-and-delete-original.md)

## CI Checks

- `source/`: `composer tests:unit` (or `vendor/bin/phpunit tests/unit/lib/content/CacheDirCleaner`) (CI job: `unit_test`, runs `composer coverage`)

## Notes

- Keep the namespace `Tent\Tests\Content\CacheDirCleaner` unchanged in every new file.
- Each new file is self-contained: duplicate `setUp()`/`tearDown()` and only the fixture constants (`NOW`, `OLD`, `OTHER_OLD`) and private helpers (`cleaner()`, `plantEntry()`, `trashEntries()`, `captureLogs()`, `sweptLine()`) that its own tests reference — copying an unused helper would trip the `phpmd_unusedcode` lint check (`composer lint`).
- Run `composer tests:unit` (or `vendor/bin/phpunit tests/unit/lib/content/CacheDirCleaner`) before and after the whole split and confirm the same number of tests/assertions pass, per the issue's testing strategy.
- Out of scope: changing any test logic, assertions, or data providers (per the issue's Scope section).
