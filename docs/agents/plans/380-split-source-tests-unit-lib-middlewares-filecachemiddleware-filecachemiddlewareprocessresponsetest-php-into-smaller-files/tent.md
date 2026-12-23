# Tent Plan: Split source/tests/unit/lib/middlewares/FileCacheMiddleware/FileCacheMiddlewareProcessResponseTest.php into smaller files

Main plan: [plan.md](plan.md)

## Overview

`source/tests/unit/lib/middlewares/FileCacheMiddleware/FileCacheMiddlewareProcessResponseTest.php` is 562 lines across 30 test methods plus 4 private helpers (`buildResponse`, `buildRequest`, `buildMiddleware`, `buildEvictingMiddleware`), over the 300-line threshold from Epic #377. Split it into 5 scenario-grouped sibling files in the same folder, namespace unchanged, each file duplicating only the private helpers it actually calls — this repo's established convention for split test files has no shared trait or base class (confirmed against the existing `OutputGuard*Test.php` siblings). No test logic, assertion, or data-provider change.

## Context

The file already lives alongside `FileCacheMiddlewareProcessRequestTest.php` (split in a sibling sub-issue of the same Epic #377), so no new subfolder is needed. The method inventory below was confirmed by reading the file directly:

| Group | Line range | Methods | Helpers used |
| --- | --- | --- | --- |
| Storage | 43-108 | `testProcessResponseStoresCache`, `testProcessResponseWrongCode`, `testProcessResponseWithConfiguredHttpCode`, `testProcessResponseWithWildCardCodes`, `testProcessResponseDoesNotOverwriteExistingCache` | `buildResponse`, `buildRequest`, `buildMiddleware` |
| Header gating | 110-321 | `testProcessResponseWithSkipCacheHeaderConfiguredAndMissingKeepsCurrentBehavior`, `testProcessResponseSkipsCacheWriteWhenSkipCacheHeaderIsPresent`, `testProcessResponseSkipsCacheWriteCaseInsensitively`, `testProcessResponseSkipsCacheWriteWhenSkipCacheHeaderIsOnlyInRequest`, `testProcessResponseWithRequireCacheHeaderNotConfiguredKeepsCurrentBehavior`, `testProcessResponseStoresCacheWhenRequireCacheHeaderIsPresentInResponse`, `testProcessResponseSkipsCacheWriteWhenRequireCacheHeaderIsMissingFromResponse`, `testProcessResponseStoresCacheWhenRequireCacheHeaderMatchesCaseInsensitively`, `testProcessResponseSkipsCacheWriteWhenRequireCacheHeaderIsOnlyInRequest`, `testProcessResponseSkipsCacheWriteWhenBothHeadersConfiguredAndBothPresentInResponse`, `testProcessResponseStoresCacheWhenBothConfiguredAndOnlyRequireCacheHeaderPresent` | `buildResponse`, `buildRequest`, `buildMiddleware` |
| Header filtering | 323-408 | `testProcessResponseStripsDefaultDangerousHeadersWithZeroConfig`, `testProcessResponseStripsHeadersConfiguredViaExcludedHeaders`, `testProcessResponseStripsHeadersConfiguredViaAdditionalExcludedHeaders`, `testProcessResponseKeepsOnlyAllowedHeadersWhenModeIsAllow`, `testProcessResponseReturnsUnfilteredResponseToTheCaller` | `buildResponse`, `buildRequest`, `buildMiddleware` |
| Eviction | 444-479 | `testProcessResponseDoesNotStoreEvictedCode`, `testProcessResponseRemovesExistingEntryWhenCodeEvicted`, `testProcessResponseStoresNonEvictedCode`, `testProcessResponseStoresErrorWhenPolicyDisabled` | `buildResponse`, `buildRequest`, `buildEvictingMiddleware` |
| Skip flag | 495-561 | `testProcessResponseDoesNotStoreWhenCacheSkippedFlagIsSet`, `testProcessResponseKeepsExistingEntryWhenCacheSkippedFlagIsSet`, `testProcessResponseStoresNothingWithRequireCacheHeaderWhenFlagIsSet`, `testProcessResponseDoesNotEvictWhenCacheSkippedFlagIsSet`, `testProcessResponseWithBareRequestFallbackBehavesAsBefore` | `buildResponse`, `buildRequest`, `buildMiddleware`, `buildEvictingMiddleware` |

This accounts for all 30 methods; none are left uncovered. The resulting Header Gating file is the largest (~280 lines including duplicated helpers/setup) — still under the 300-line threshold, but the one to watch if it grows further.

## Steps

- [01 — Create FileCacheMiddlewareProcessResponseStorageTest.php](tent/01-create-storage-test.md)
- [02 — Create FileCacheMiddlewareProcessResponseHeaderGatingTest.php](tent/02-create-header-gating-test.md)
- [03 — Create FileCacheMiddlewareProcessResponseHeaderFilteringTest.php](tent/03-create-header-filtering-test.md)
- [04 — Create FileCacheMiddlewareProcessResponseEvictionTest.php](tent/04-create-eviction-test.md)
- [05 — Create FileCacheMiddlewareProcessResponseSkipFlagTest.php](tent/05-create-skip-flag-test.md)
- [06 — Remove the original file and verify parity](tent/06-remove-original-and-verify.md)

## CI Checks

- `source`: `composer tests:unit` or `vendor/bin/phpunit tests/unit/lib/middlewares/FileCacheMiddleware` (CI job: `unit_test`)

## Notes

- No new top-level folder is introduced; the owning agent is `tent`, confirmed in the issue.
- No shared trait or base class: duplicate `buildResponse`/`buildRequest`/`buildMiddleware`/`buildEvictingMiddleware` into each new file per the established convention (e.g. `OutputGuardBufferTest.php`/`OutputGuardModeTest.php` each independently redeclare their own helpers).
- Confirm before/after that `composer tests:unit` reports the same total test and assertion counts (562-line file becomes 5 files with no coverage loss).
