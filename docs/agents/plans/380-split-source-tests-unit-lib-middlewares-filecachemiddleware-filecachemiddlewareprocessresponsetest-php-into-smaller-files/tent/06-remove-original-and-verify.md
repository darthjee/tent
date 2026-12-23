# Remove the original file and verify parity

Once all 30 methods have been moved into the 5 new sibling files (steps 01-05) and each compiles standalone, delete the original `FileCacheMiddlewareProcessResponseTest.php`. Run `composer tests:unit` (or `vendor/bin/phpunit tests/unit/lib/middlewares/FileCacheMiddleware`) before and after the split and confirm the same total number of tests and assertions pass, with no method lost or duplicated across files.

## Files to Change

- `source/tests/unit/lib/middlewares/FileCacheMiddleware/FileCacheMiddlewareProcessResponseTest.php` — delete, now fully superseded by the 5 sibling files.
