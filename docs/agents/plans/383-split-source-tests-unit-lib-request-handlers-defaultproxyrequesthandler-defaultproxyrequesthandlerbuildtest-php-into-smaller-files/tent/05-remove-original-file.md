# Remove the original file

Delete `DefaultProxyRequestHandlerBuildTest.php` now that all 18 of its test methods live in the 4 sibling files created in steps 1–4 (`DefaultProxyRequestHandlerBuildCacheMiddlewareTest.php`, `DefaultProxyRequestHandlerBuildHeaderFilterTest.php`, `DefaultProxyRequestHandlerBuildMiddlewareOrderTest.php`, `DefaultProxyRequestHandlerBuildTimeoutTest.php`). Run `composer tests:unit` (or `vendor/bin/phpunit tests/unit/lib/request_handlers/DefaultProxyRequestHandler`) before this step (4 new files + original, duplicated) and after (4 new files only) to confirm the same total test/assertion counts, per the issue's testing strategy.

## Files to Change

- `source/tests/unit/lib/request_handlers/DefaultProxyRequestHandler/DefaultProxyRequestHandlerBuildTest.php` — deleted
