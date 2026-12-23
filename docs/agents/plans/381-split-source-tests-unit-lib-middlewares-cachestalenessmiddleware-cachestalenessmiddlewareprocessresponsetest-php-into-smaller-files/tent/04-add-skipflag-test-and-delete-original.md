# Add CacheStalenessMiddlewareProcessResponseSkipFlagTest and delete the original file

Create `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareProcessResponseSkipFlagTest.php`, moving the cache-skip-flag methods out of `CacheStalenessMiddlewareProcessResponseTest.php` verbatim, with no change to their logic, assertions or data providers:

- `testNoRefreshScheduledWhenCacheSkippedFlagIsSet`
- `testNoRefreshNorEvictionWhenCacheSkippedFlagIsSetWithEvictOn`

Same namespace (`Tent\Tests\Middlewares\CacheStalenessMiddleware`) and `require_once` loader line as the original. Carry over `setUp()`/`tearDown()` plus only the private helpers these two methods actually call, and trim `use` statements to what the file now needs.

Once all four sibling files (this one, plus the Guards/Refresh/Eviction files from steps 01–03) hold all 26 original test methods between them, delete the original `CacheStalenessMiddlewareProcessResponseTest.php`. Before deleting, run `composer tests:unit` (or `vendor/bin/phpunit tests/unit/lib/middlewares/CacheStalenessMiddleware`) and confirm the same total number of tests and assertions pass as before the split (26 test methods across the 4 new files, same assertion count as the original file had).

## Files to Change

- `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareProcessResponseSkipFlagTest.php` — new file with the 2 skip-flag test methods plus their required setup/helpers.
- `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareProcessResponseTest.php` — delete, now fully superseded by the 4 sibling files.
