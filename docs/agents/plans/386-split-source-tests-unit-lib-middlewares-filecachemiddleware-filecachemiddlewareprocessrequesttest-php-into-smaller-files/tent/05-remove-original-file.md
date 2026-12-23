# Remove the original file

Delete `FileCacheMiddlewareProcessRequestTest.php`, now fully superseded by the 4 sibling files from steps 01–04. Run `composer tests:unit` (or `vendor/bin/phpunit tests/unit/lib/middlewares/FileCacheMiddleware`) and confirm the same total number of tests and assertions pass as before the split (17 test methods preserved across the 4 new files, none lost or duplicated). Also run the project's static-analysis/lint checks (e.g. phpmd) on the new files, since splitting a class can surface previously-masked unused-import or unused-property warnings, as happened in a sibling split for issue #380.

## Files to Change

- `source/tests/unit/lib/middlewares/FileCacheMiddleware/FileCacheMiddlewareProcessRequestTest.php` — delete, superseded by `FileCacheMiddlewareProcessRequestBasicsTest.php`, `FileCacheMiddlewareProcessRequestHeaderGatingTest.php`, `FileCacheMiddlewareProcessRequestEvictionTest.php`, `FileCacheMiddlewareProcessRequestSkipFlagTest.php`
