# Tent Plan: Split source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareBuildTest.php into smaller files

Main plan: [plan.md](plan.md)

## Context

`source/tests/unit/lib/middlewares/CacheStalenessMiddleware/CacheStalenessMiddlewareBuildTest.php` is 369 lines long, over the 300-line threshold set in Epic #377. Sibling files already split out of this same class (`CacheStalenessMiddlewareSentinelAgeTest.php`, `...SentinelLifecycleTest.php`, `...SentinelLoggingTest.php`, `...SentinelSafetyTest.php`, from issue #379) show the established split pattern for this folder: each new file duplicates the class's `setUp()`/`tearDown()` and only the private helper methods and data providers its own tests actually call, keeps the namespace unchanged, and the originally covered scenarios are preserved exactly (no logic/assertion/data-provider changes).

## Steps

- [01 — Add CacheStalenessMiddlewareBuildBasicsTest](tent/01-add-basics-test.md)
- [02 — Add CacheStalenessMiddlewareBuildDeprecatedAttributesTest](tent/02-add-deprecated-attributes-test.md)
- [03 — Add CacheStalenessMiddlewareBuildEvictOnTest](tent/03-add-evict-on-test.md)
- [04 — Add CacheStalenessMiddlewareBuildSentinelTest and delete the original](tent/04-add-sentinel-test-and-delete-original.md)

## CI Checks

- `source/`: `composer tests:unit` (or `vendor/bin/phpunit tests/unit/lib/middlewares/CacheStalenessMiddleware`) (CI job: `unit_test`, runs `composer coverage`)

## Notes

- Keep the namespace `Tent\Tests\Middlewares\CacheStalenessMiddleware` unchanged in every new file.
- Each new file is self-contained: duplicate `setUp()`/`tearDown()` as in the original, and only the private helpers/data providers that its own tests reference — copying an unused helper would trip the `phpmd_unusedcode` lint check (`composer lint`).
- Run `composer tests:unit` (or `vendor/bin/phpunit tests/unit/lib/middlewares/CacheStalenessMiddleware`) before and after the whole split and confirm the same number of tests/assertions pass, per the issue's testing strategy.
- Out of scope: changing any test logic, assertions, or data providers (per the issue's Scope section).
