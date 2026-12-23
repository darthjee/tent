# Delete the original file and verify parity

Once every one of the 29 test methods (and `setUp`/`tearDown`, private helpers, and data providers) has a verified new home in the four sibling files from the previous steps, delete the original file outright — no pointer or shell class is kept, matching the `OutputGuardTest.php` split (commit `ec05f01`), which removed the original 1267-line file entirely once its 11 sibling files existed.

Run `composer tests:unit` (or `vendor/bin/phpunit tests/unit/lib/middlewares/CacheStalenessMiddleware`) from `source/`, before deleting the original (to get the "before" count) and after (to get the "after" count), and confirm the same number of tests and assertions pass in both runs — this is the issue's own testing strategy. Also confirm no test name, namespace, or data provider was duplicated or dropped in the move.

## Files to Change

- `source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareSentinelTest.php` — delete
