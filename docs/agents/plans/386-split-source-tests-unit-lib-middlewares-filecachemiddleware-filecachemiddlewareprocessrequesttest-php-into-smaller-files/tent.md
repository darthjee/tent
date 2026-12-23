# Tent Plan: Split source/tests/unit/lib/middlewares/FileCacheMiddleware/FileCacheMiddlewareProcessRequestTest.php into smaller files

Main plan: [plan.md](plan.md)

## Steps

- [01 — Extract Basics test group](tent/01-extract-basics-test-group.md)
- [02 — Extract Header Gating test group](tent/02-extract-header-gating-test-group.md)
- [03 — Extract Eviction test group](tent/03-extract-eviction-test-group.md)
- [04 — Extract Skip Flag test group](tent/04-extract-skip-flag-test-group.md)
- [05 — Remove the original file](tent/05-remove-original-file.md)

## CI Checks

- `source/tests/unit/lib/middlewares/FileCacheMiddleware`: `vendor/bin/phpunit tests/unit/lib/middlewares/FileCacheMiddleware` (CI job: `unit_test`)

## Notes

- Namespace stays `Tent\Tests\Middlewares\FileCacheMiddleware` in every new file; keep the `require_once __DIR__ . '/../../../../support/loader.php';` line and the existing `use` statements, copied verbatim into each sibling file (trim unused ones per file if any end up unused).
- Each sibling file gets its own copy of the shared `setUp()`/`tearDown()` fixture (temp cache dir, `Logger::setInstance`) and of whichever private helper methods (`buildRequest`, `buildMiddleware`, `buildCache`, `buildCacheWithCode`) its own test methods actually call — no shared base class is introduced, matching the pattern already used for sibling splits of Epic #377 (e.g. issue #380's `FileCacheMiddlewareProcessResponseTest.php` split).
- Run `composer tests:unit` (or the scoped `vendor/bin/phpunit` command above) before starting and after each extraction step to confirm the same number of tests/assertions pass throughout, per the issue's testing strategy.
- Out of scope, per the issue: no change to test logic, assertions, or data providers — this is a pure move.
