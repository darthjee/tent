# Issue: Split source/tests/unit/lib/request_handlers/DefaultProxyRequestHandler/DefaultProxyRequestHandlerCachedTest.php into smaller files

## Description

Part of Epic #377. `DefaultProxyRequestHandlerCachedTest.php` already lives inside `source/tests/unit/lib/request_handlers/DefaultProxyRequestHandler/`, next to the `Build*`, `NoCache`, `SkipCache` and `Staleness` test files.

## Problem

The file is 302 lines long, just over the 300-line threshold set in #377.

## Expected Behavior
The same 9 tests run and pass from two files in the same folder, with the same number of assertions, and the original file no longer exists.

## Solution

Replace the file with two sibling files in the same folder, namespace unchanged, holding its 9 test methods:

| Section file | Scenario covered |
| --- | --- |
| `DefaultProxyRequestHandlerCachedBasicsTest.php` | Request building and serving from cache: `testHandleRequestBuildsCorrectUrlWithCache`, `testHandleRequestAppendsQueryStringWithoutCache`, `testHandleRequestAppliesDefaultHeaderMiddlewares`, `testHandleRequestReturnsResponseWithCorrectData`, `testHandleRequestUsesFilteredQueryForCacheKey` |
| `DefaultProxyRequestHandlerCachedHeaderGatingTest.php` | `skip_cache_header` / `require_cache_header` behavior and header stripping: `testHandleRequestSkipsCacheWhenSkipCacheHeaderIsPresent`, `testHandleRequestCachesUpstreamResponseWhenRequireCacheHeaderIsPresent`, `testHandleRequestStripsDefaultDangerousHeadersFromCacheStorage`, `testHandleRequestDoesNotCacheUpstreamResponseWhenRequireCacheHeaderIsMissing` |

- Delete the original file once all methods have moved.
- Each new file carries its own copy of the fixture it needs (`setUp`, `tearDown`, properties, `initVariables`, `buildProcessingRequest`, `buildCache`), as the sibling splits of #377 did.
- Each new file keeps only the imports and private properties it uses, so no unused-code warnings are introduced.

### Alternatives considered

- **Trimming the single file below 300 lines**: rejected, since it means changing test code (e.g. extracting a mock-client helper) rather than purely moving it.
- **Shared trait or base class for the fixture**: rejected, out of scope per #377.

### Edge cases

- The new `HeaderGating` name avoids confusion with the existing `DefaultProxyRequestHandlerSkipCacheTest.php`, which is left untouched.
- PHPUnit discovers tests recursively, so no configuration change is needed.

### Backward compatibility

Test-only change. No production code is touched and CI runs PHPUnit over directories, not specific files. Performance and security are not affected.

### Testing strategy

Run `composer tests:unit` (or `vendor/bin/phpunit tests/unit/lib/request_handlers/DefaultProxyRequestHandler`) before and after and confirm the same number of tests and assertions pass.

### Scope

In scope: moving the test methods of this one file into the two new sibling files.

Out of scope: changing any test logic, assertions or data providers; the other test files in the folder.

Owning agent: `tent`.
