# Remove the original file

Delete `CacheDirCleanerRenameTest.php`, now fully superseded by the 4 sibling files from steps 01–04. Run `composer tests:unit` (or `vendor/bin/phpunit tests/unit/lib/content/CacheDirCleaner`) and confirm the same total number of tests and assertions pass as before the split (18 test methods preserved across the 4 new files, none lost or duplicated). Also run the project's static-analysis/lint checks (e.g. phpmd) on the new files, since splitting a class can surface previously-masked unused-import or unused-property warnings, as happened in the sibling split for issue #380.

## Files to Change

- `source/tests/unit/lib/content/CacheDirCleaner/CacheDirCleanerRenameTest.php` — delete, superseded by `CacheDirCleanerRenameBasicsTest.php`, `CacheDirCleanerRenameRaceTest.php`, `CacheDirCleanerRenameFallbackTest.php`, `CacheDirCleanerRenameGuardTest.php`
