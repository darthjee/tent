# tent Plan: Split source/tests/unit/lib/request_handlers/DefaultProxyRequestHandler/DefaultProxyRequestHandlerBuildTest.php into smaller files

Main plan: [plan.md](plan.md)

## Context

`DefaultProxyRequestHandlerBuildTest.php` (432 lines) exercises `DefaultProxyRequestHandler::build()` across 18 test methods, already past the 300-line threshold from Epic #377. Three sibling files already exist in the same folder (`DefaultProxyRequestHandlerCachedTest.php`, `DefaultProxyRequestHandlerNoCacheTest.php`, `DefaultProxyRequestHandlerSkipCacheTest.php`, `DefaultProxyRequestHandlerStalenessTest.php`), so this split adds further siblings — no new subfolder, namespace unchanged (`Tent\Tests\RequestHandlers\DefaultProxyRequestHandler`).

Grouping by scenario (counts below are test methods, `testBuildRejectsInvalidTimeouts` also carries a `@dataProvider`):

- **CacheMiddleware** (8): whether/how `FileCacheMiddleware` is wired in — cache on/off, custom cache path, request hasher, require-cache-header.
- **HeaderFilter** (5): excluded/allowed response headers passed to `FileCacheMiddleware`.
- **MiddlewareOrder** (3): `filterQueryParams` and prepend-middleware ordering.
- **Timeout** (2): `connect_timeout`/`timeout` validation, via `invalidTimeoutProvider`.

Each new file is self-contained (own `setUp`/`tearDown`, own copy of only the private helper methods its own tests call), matching the convention used by the already-merged `CacheDirCleanerRenameTest` split (issue #382): no shared trait, full `use` imports per file.

## Steps

- [01 — Extract CacheMiddleware group](tent/01-extract-cache-middleware-group.md)
- [02 — Extract HeaderFilter group](tent/02-extract-header-filter-group.md)
- [03 — Extract MiddlewareOrder group](tent/03-extract-middleware-order-group.md)
- [04 — Extract Timeout group](tent/04-extract-timeout-group.md)
- [05 — Remove the original file](tent/05-remove-original-file.md)

## Files to Change

- `source/tests/unit/lib/request_handlers/DefaultProxyRequestHandler/DefaultProxyRequestHandlerBuildCacheMiddlewareTest.php` — new, 8 test methods
- `source/tests/unit/lib/request_handlers/DefaultProxyRequestHandler/DefaultProxyRequestHandlerBuildHeaderFilterTest.php` — new, 5 test methods
- `source/tests/unit/lib/request_handlers/DefaultProxyRequestHandler/DefaultProxyRequestHandlerBuildMiddlewareOrderTest.php` — new, 3 test methods
- `source/tests/unit/lib/request_handlers/DefaultProxyRequestHandler/DefaultProxyRequestHandlerBuildTimeoutTest.php` — new, 2 test methods + data provider
- `source/tests/unit/lib/request_handlers/DefaultProxyRequestHandler/DefaultProxyRequestHandlerBuildTest.php` — removed, superseded by the 4 files above

## CI Checks

- `source/`: `composer coverage` (or `composer tests:unit`) (CI job: `unit_test`)

## Notes

- Keep each new file's imports (`use ...`) trimmed to only what that file actually references — do not copy the full original `use` block verbatim into every sibling.
- Verify the final test/assertion counts for the `DefaultProxyRequestHandler` folder match before and after (same total as the single `composer tests:unit` run against the original file), per the issue's testing strategy.
