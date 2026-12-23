# Tent Plan: Split source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareSentinelTest.php into smaller files

Main plan: [plan.md](plan.md)

## Context

`source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareSentinelTest.php` is 775 lines and holds 29 test methods (`setUp`/`tearDown` plus private helpers and data providers), the second-largest file flagged by Epic #377's report. The folder already holds three sibling files split the same way for other scenarios of the same class (`CacheStalenessMiddlewareBuildTest.php`, `CacheStalenessMiddlewareProcessResponseTest.php`, `CacheStalenessMiddlewareOverlongPathTest.php`), so this issue only adds further siblings — no new subfolder.

Follow the precedent set by the recent `OutputGuardTest.php` split (issue #378, PR #390, commit `ec05f01`): each new sibling file is a fully self-contained `TestCase` with its own `namespace`, `require_once __DIR__ . '/../../../../support/loader.php';`, `use` imports, `setUp()`/`tearDown()`, and only the private helpers/data providers/constants/properties that its own tests actually need — duplicated across files rather than shared through a trait or base class, exactly as `OutputGuardBufferTest.php`, `OutputGuardModeTest.php`, etc. do today. The original file is deleted once every method has a new home (the `OutputGuardTest.php` split deleted the original 1267-line file outright; no `CacheStalenessMiddlewareSentinelTest.php` pointer or shell class is kept).

All four new files share the namespace `Tent\Tests\Middlewares\CacheStalenessMiddleware` and the `FolderLocation`/`ProcessingRequest`/`Response`/`FileCache`/`CacheHit`/`ExcludedHeaderFilter`/`HttpClientInterface`/`Logger`/`LoggerInstance`/`NullLoggerInstance`/`CapturingLoggerInstance`/`FileSystemUtils`/`CacheStalenessMiddleware` imports the original file uses — each file keeps only the subset its own code references.

A helper that is central to every group is `buildMiddleware()`: its default `$scheduler` closure calls `$this->sentinelState()` internally, so **every** file that calls `buildMiddleware()` (all four do) must also carry its own copy of `sentinelState()`, and the `$scheduled`/`$scheduledContents`/`$refreshes` properties it populates — this is easy to miss since `sentinelState()` looks Lifecycle/Safety-specific at a glance.

## Steps

- [01 — Create CacheStalenessMiddlewareSentinelLifecycleTest.php](tent/01-create-lifecycle-test.md)
- [02 — Create CacheStalenessMiddlewareSentinelSafetyTest.php](tent/02-create-safety-test.md)
- [03 — Create CacheStalenessMiddlewareSentinelAgeTest.php](tent/03-create-age-test.md)
- [04 — Create CacheStalenessMiddlewareSentinelLoggingTest.php](tent/04-create-logging-test.md)
- [05 — Delete the original file and verify parity](tent/05-delete-original-and-verify.md)

## CI Checks

- `source`: `composer tests:unit` (or `vendor/bin/phpunit tests/unit/lib/middlewares/CacheStalenessMiddleware`) (CI job: `unit_test`, which runs the broader `composer coverage`)

## Notes

- Out of scope: changing any test logic, assertions, or data providers — this is a pure relocation of existing methods.
- Refine the exact grouping if, while moving code, a method turns out to fit another group's scenario better than the issue's table suggests (the table was verified against the current file and is accurate, but PHPUnit requires every method that is actually relocated to keep its behavior identical).
