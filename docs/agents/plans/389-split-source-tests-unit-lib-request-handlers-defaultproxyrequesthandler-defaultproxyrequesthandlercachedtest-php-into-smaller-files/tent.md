# Tent Plan: Split DefaultProxyRequestHandlerCachedTest.php into smaller files

Issue: [389-split-source-tests-unit-lib-request-handlers-defaultproxyrequesthandler-defaultproxyrequesthandlercachedtest-php-into-smaller-files.md](../../issues/389-split-source-tests-unit-lib-request-handlers-defaultproxyrequesthandler-defaultproxyrequesthandlercachedtest-php-into-smaller-files.md)

Main plan: [plan.md](plan.md)

## Overview
Replace `DefaultProxyRequestHandlerCachedTest.php` with two sibling files, moving its 9 test methods unchanged.

## Context
Part of Epic #377 (300-line threshold). The folder `source/tests/unit/lib/request_handlers/DefaultProxyRequestHandler/` already exists, so the namespace (`Tent\Tests\RequestHandlers\DefaultProxyRequestHandler`) and the `require_once` path to `support/loader.php` stay the same. Sibling splits (#383, #386) copied the fixture into each new file.

Run the unit tests before changing anything and note the test and assertion counts.

## Implementation Steps

### Step 1 — Create DefaultProxyRequestHandlerCachedBasicsTest.php
Move these methods, unchanged: `testHandleRequestBuildsCorrectUrlWithCache`, `testHandleRequestAppendsQueryStringWithoutCache`, `testHandleRequestAppliesDefaultHeaderMiddlewares`, `testHandleRequestReturnsResponseWithCorrectData`, `testHandleRequestUsesFilteredQueryForCacheKey`. Copy `setUp`, `tearDown`, the used properties, `initVariables`, `buildProcessingRequest` and `buildCache`. The class name matches the file name. Keep only the imports used (`HttpClientInterface` is not needed). Remove the moved methods from the original file.

### Step 2 — Create DefaultProxyRequestHandlerCachedHeaderGatingTest.php and delete the original
Move the remaining methods, unchanged: `testHandleRequestSkipsCacheWhenSkipCacheHeaderIsPresent`, `testHandleRequestCachesUpstreamResponseWhenRequireCacheHeaderIsPresent`, `testHandleRequestStripsDefaultDangerousHeadersFromCacheStorage`, `testHandleRequestDoesNotCacheUpstreamResponseWhenRequireCacheHeaderIsMissing`, with the same fixture copy and only the imports used. Delete `DefaultProxyRequestHandlerCachedTest.php`.

## Files to Change
All under `source/tests/unit/lib/request_handlers/DefaultProxyRequestHandler/`:
- `DefaultProxyRequestHandlerCachedBasicsTest.php` — new, 5 tests
- `DefaultProxyRequestHandlerCachedHeaderGatingTest.php` — new, 4 tests
- `DefaultProxyRequestHandlerCachedTest.php` — deleted

## CI Checks
- `source`: `docker compose run --rm tent_tests composer tests:unit` (CI job: `unit_test`, runs `composer coverage`)
- `source`: `docker compose run --rm tent_tests composer lint` (CI job: `checks`)

## Notes
- `composer lint` includes PHPMD unused-code checks on tests; drop any copied property that is never read.
- The duplicated fixture may be flagged by Codacy as duplication; accepted, as in the sibling splits.
