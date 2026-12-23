# Remove the original file

Delete `CacheDirCleanerRecursiveRemovalTest.php`, now fully superseded by the 3 sibling files from steps 01–03. Run `composer tests:unit` (or `vendor/bin/phpunit tests/unit/lib/content/CacheDirCleaner`) and confirm the same total number of tests and assertions pass as before the split (11 test methods preserved across the 3 new files, none lost or duplicated). Also run the project's static-analysis/lint checks (e.g. phpmd) on the new files, since splitting a class can surface previously-masked unused-import or unused-property warnings, as happened in sibling splits for earlier issues of Epic #377.

## Files to Change

- `source/tests/unit/lib/content/CacheDirCleaner/CacheDirCleanerRecursiveRemovalTest.php` — delete, superseded by `CacheDirCleanerRecursiveRemovalBasicsTest.php`, `CacheDirCleanerRecursiveRemovalRaceTest.php`, `CacheDirCleanerRecursiveRemovalSymlinkSafetyTest.php`
