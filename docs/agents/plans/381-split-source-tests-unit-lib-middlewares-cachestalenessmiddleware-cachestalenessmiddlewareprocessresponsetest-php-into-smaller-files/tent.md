# Tent Plan: Split source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareProcessResponseTest.php into smaller files

Main plan: [plan.md](plan.md)

## Steps

- [01 — Add CacheStalenessMiddlewareProcessResponseGuardsTest](tent/01-add-guards-test.md)
- [02 — Add CacheStalenessMiddlewareProcessResponseRefreshTest](tent/02-add-refresh-test.md)
- [03 — Add CacheStalenessMiddlewareProcessResponseEvictionTest](tent/03-add-eviction-test.md)
- [04 — Add CacheStalenessMiddlewareProcessResponseSkipFlagTest and delete the original file](tent/04-add-skipflag-test-and-delete-original.md)

## CI Checks

- `source/tests/unit/lib/middlewares/CacheStalenessMiddleware`: `composer tests:unit` (CI job: `unit_test`)

## Notes

- Out of scope: changing any test logic, assertions, or data providers — only moving methods between files.
- Keep the namespace (`Tent\Tests\Middlewares\CacheStalenessMiddleware`) and the `require_once __DIR__ . '/../../../../support/loader.php';` line unchanged in every new sibling file.
- `setUp()`/`tearDown()` and each private helper method (`buildStaleRequest`, `clientReturning`, `buildNeverRefreshingMiddleware`, `buildEvictingMiddleware`, `buildMiddleware`, `inject`, `storeCache`, `storeCacheWithoutTimestamp`, `overrideTimestamp`, `serveFromCache`, `buildResponse`, `buildRequest`) must be duplicated into every sibling file that calls it — only the subset each file actually uses, mirroring the sibling split already done for `CacheStalenessMiddlewareSentinelTest.php` (issue #379).
- Only import (`use`) statements actually needed by a sibling file's own methods/helpers belong in that file.
- Run `composer tests:unit` (or `vendor/bin/phpunit tests/unit/lib/middlewares/CacheStalenessMiddleware`) before and after, and confirm the same number of tests and assertions pass.
