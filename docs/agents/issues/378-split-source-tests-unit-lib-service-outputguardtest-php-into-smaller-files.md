# Issue: Split source/tests/unit/lib/service/OutputGuardTest.php into smaller files

## Description

Part of Epic #377 ("Split oversized PHP unit test files into smaller files in subfolders"). `OutputGuardTest.php` is the largest file in that report (1267 lines, ~59 test methods) and the only one of the 12 not already inside a per-class subfolder — unlike the `CacheStalenessMiddleware`/`FileCacheMiddleware`/`CacheDirCleaner`/`DefaultProxyRequestHandler`/`FileCache` groups, it sits flat in `source/tests/unit/lib/service/`.

## Problem

`source/tests/unit/lib/service/OutputGuardTest.php` is 1267 lines long, far over the 300-line threshold set in #377.

## Expected Behavior

- `source/tests/unit/lib/service/OutputGuardTest.php` is replaced by a `source/tests/unit/lib/service/OutputGuard/` folder containing 9 section files, grouped by scenario, each well under 300 lines.
- Every test method moves into exactly one of the new files; none is duplicated, dropped, or changed.
- The namespace of every new file is `Tent\Tests\Service\OutputGuard`, and the `require_once __DIR__ . '/../../../support/loader.php'` line gains one more `../` for the extra nesting.
- `composer tests:unit` (or `vendor/bin/phpunit tests/unit/lib/service/OutputGuard`) reports the same number of tests and assertions, before and after.

## Solution

Create `source/tests/unit/lib/service/OutputGuard/` and move the file's test methods into these scenario-grouped files:

| Section file | Scenario covered (by test method) |
| --- | --- |
| `OutputGuardModeTest.php` | Mode selection from environment and value validation/escaping (`testFromEnvironmentSelectsTheMode`, `testUnknownValue*`, `testValidValueIsNotReported`) |
| `OutputGuardBufferTest.php` | Buffer open/discard/capture mechanics (`testModeOffOpensNoBuffer...`, `testDiscard...`, `testStartTwiceOpensASingleBuffer`, `testModeLogReportsTheByteCountAndTheExcerpt`, `testExcerpt*`, `testSilentModesWriteNoLogLine`, `testEmptyBufferWritesNoLogLine`, `testCaptureDropsEveryChunkAndKeepsOnlyTheExcerpt`, `testOutputLargerThanTheChunkSizeIsCountedAndDropped`, `testNestedBuffersAreUnwoundAndCounted`, `testBufferOpenedBeforeStartSurvivesDiscard`) |
| `OutputGuardExternalCloseTest.php` | Buffers closed/ended by user code and how the guard reports it (`testBufferClosedByUserCode*`, `testBufferEndedByUserCode*`, `testEarlyClose*`, `testBufferStillInPlaceOnFailure...`, `testModeOffNeverReportsAnEarlyClose`, `testBufferKeptByTheGuard...`, `testGuardClosingItsBufferOn*`, `testDiscardAfterCloseKeepsLaterOutputAndBuffers`) |
| `OutputGuardShutdownRegistrationTest.php` | Shutdown handler registration and `ini` settings (`testStartRegistersOneShutdownHandlerAndHidesErrors`, `testStartTurnsErrorLoggingOnWhenItWasOff`, `testStartKeepsErrorLoggingWhenItWasOn`, `testStartTwiceRegistersASingleShutdownHandler`, `testModeOffRegistersNothingAndKeepsTheIniSettings`) |
| `OutputGuardFallbackSinkTest.php` | Behavior when the logger isn't loaded (`test*GoesToTheFallbackSinkWhenLoggerIsNotLoaded`) |
| `OutputGuardShutdownOutcomeTest.php` | Completed/uncompleted request, with/without a fatal error (`testRegisteredHandlerAnswersAnUncompletedRequest`, `testCompletedRequestWithoutFatalErrorIsLeftAlone`, `testCompletedRequestWithFatalErrorIsAnsweredWithAServerError`, `testCompletedRequestWithFatalErrorAndSentHeadersIsOnlyLogged`, `testCompletedRequestWithFatalErrorKeepsBuffersOpenedAfterDiscard`, `testUncompletedRequestWithoutFatalErrorIsAnsweredWithAServerError`) |
| `OutputGuardFailureMessageTest.php` | Fatal-error type naming and message escaping/truncation (`testFatalErrorTypeIsNamedInTheLog`, `testFailureMessageIsEscapedTruncatedAndKeptOutOfTheErrorLine`, `testFailureMessageIsNotMarkedWhenItIsLoggedWhole`, `testUncompletedRequestWithSentHeadersIsOnlyLogged`) |
| `OutputGuardFailureBufferTest.php` | Buffer draining/wiping when the request fails (`testFailureDrainsTheBuffersOpenedAboveTheGuard`, `testFailureKeepsTheBuffersOpenedBeforeTheGuard`, `testBufferWipedByPhpIsNotReportedAsClosedEarly`, `testStrayOutputOfAWipedBufferIsStillReported`) |
| `OutputGuardFailureReportingTest.php` | Mode-specific failure reporting and remaining shutdown edge cases (`testModeLogReportsTheStrayOutputAndTheFailure`, `testModeDiscardReportsOnlyTheFailure`, `testFailedRequestReportsTheUnknownValue`, `testModeOffHandlesNoFailure`, `testGuardNeverStartedHandlesNoFailure`, `testSecondShutdownCallDoesNothing`, `testFailureInsideDiscardIsStillAnsweredWithAServerError`) |

This 9-file grouping already accounts for a finding made while refining this issue: a naive 6-file split (the original Epic #377 proposal) would have left a single `OutputGuardFatalErrorTest.php` at ~500 lines / 22 tests — itself over the 300-line threshold. The table above replaces that one group with the four `OutputGuard{ShutdownOutcome,FailureMessage,FailureBuffer,FailureReporting}Test.php` files instead, each in the same 65-150 line range already used by this convention's existing sibling files (e.g. `CacheStalenessMiddlewareOverlongPathTest.php` at 85 lines, `FileCacheMiddlewareSymmetryTest.php` at 272 lines, `CacheDirCleanerGuardTest.php` at 296 lines).

### Edge cases

`OutputGuard`'s shutdown-handler registration (`register_shutdown_function`) is constructor-injected as `shutdownRegistrar`, and every test supplies a fake collecting into a per-test-instance `$this->registrations` array instead of the real function. No real shutdown handler is ever registered during tests, and there is no shared/static state across test classes — each test file stays fully isolated no matter how the methods are regrouped, so there's no cross-file ordering risk from this split.

### Alternative solutions

Considered whether 9 files is too many: no — it matches the size of already-existing sibling files in other classes' test folders under this same splitting convention (65-296 lines each), so it's consistent with repo precedent rather than over-fragmenting.

### Performance & security considerations

Not applicable — confirmed no production code is touched; this issue only moves test files.

### Scope

In scope: creating the folder, moving test methods into the new files, updating the namespace and the `require_once` path.

Out of scope: changing any test logic, assertions, or data providers; `OutputGuardTest.php`'s own test coverage.

Owning agent: `tent`.

## Benefits

- Each scenario in `OutputGuard`'s behavior gets a focused, easy-to-navigate file instead of one 1267-line scroll.
- Brings the last flat test file in the report in line with the per-class-folder convention already used by the other 11 files in Epic #377.
- Resolves 1 of the 12 files tracked by Epic #377.
