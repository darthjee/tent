# Plan: Split source/tests/unit/lib/service/OutputGuardTest.php into smaller files

Main plan: [plan.md](plan.md)

## Implementation Steps

### Step 1 — Create the `OutputGuard/` folder and split the test file

Create `source/tests/unit/lib/service/OutputGuard/` and move every test method out of `source/tests/unit/lib/service/OutputGuardTest.php` into 9 new files inside it, grouped by scenario:

- `OutputGuardModeTest.php` — mode selection from environment and value validation/escaping (`testFromEnvironmentSelectsTheMode`, `testUnknownValueDiscardsAndIsReportedOnlyOnce`, `testUnknownValueIsEscapedAndTruncated`, `testValidValueIsNotReported`)
- `OutputGuardBufferTest.php` — buffer open/discard/capture mechanics (`testModeOffOpensNoBufferAndSwallowsNothing`, `testDiscardDropsTheContentAndRestoresTheBufferLevel`, `testStartTwiceOpensASingleBuffer`, `testModeLogReportsTheByteCountAndTheExcerpt`, `testExcerptIsNotMarkedWhenItHoldsTheWholeOutput`, `testExcerptIsCappedAndMarkedAsTruncated`, `testExcerptEscapesControlCharacters`, `testSilentModesWriteNoLogLine`, `testEmptyBufferWritesNoLogLine`, `testSecondDiscardDoesNothing`, `testDiscardWithoutStartTouchesNoBuffer`, `testCaptureDropsEveryChunkAndKeepsOnlyTheExcerpt`, `testOutputLargerThanTheChunkSizeIsCountedAndDropped`, `testNestedBuffersAreUnwoundAndCounted`, `testBufferOpenedBeforeStartSurvivesDiscard`)
- `OutputGuardExternalCloseTest.php` — buffers closed/ended by user code and how the guard reports it (`testBufferClosedByUserCodeIsReportedAndNoOtherBufferIsTouched`, `testBufferClosedByUserCodeIsNotReportedInModeDiscard`, `testBufferEndedByUserCodeIsReportedWhenTheRequestSucceeds`, `testBufferEndedByUserCodeIsReportedWhenTheRequestFails`, `testEarlyCloseIsReportedBeforeTheStrayOutputAndTheFailure`, `testBufferStillInPlaceOnFailureIsNotReportedAsClosedEarly`, `testEarlyCloseIsReportedOnFailureWhenTheHeadersWereSent`, `testUnwoundBufferIsNotReportedOnFailureInModeDiscard`, `testModeOffNeverReportsAnEarlyClose`, `testBufferKeptByTheGuardIsNotReportedAsClosedEarly`, `testGuardClosingItsBufferOnSuccessIsNotTakenForAnExternalUnwind`, `testGuardClosingItsBufferOnFailureIsNotTakenForAnExternalUnwind`, `testDiscardAfterCloseKeepsLaterOutputAndBuffers`)
- `OutputGuardShutdownRegistrationTest.php` — shutdown handler registration and `ini` settings (`testStartRegistersOneShutdownHandlerAndHidesErrors`, `testStartTurnsErrorLoggingOnWhenItWasOff`, `testStartKeepsErrorLoggingWhenItWasOn`, `testStartTwiceRegistersASingleShutdownHandler`, `testModeOffRegistersNothingAndKeepsTheIniSettings`)
- `OutputGuardFallbackSinkTest.php` — behavior when the logger isn't loaded (`testStrayOutputGoesToTheFallbackSinkWhenLoggerIsNotLoaded`, `testEarlyCloseAndUnknownValueGoToTheFallbackSinkWhenLoggerIsNotLoaded`, `testFailureLinesGoToTheFallbackSinkWhenLoggerIsNotLoaded`)
- `OutputGuardShutdownOutcomeTest.php` — completed/uncompleted request, with/without a fatal error (`testRegisteredHandlerAnswersAnUncompletedRequest`, `testCompletedRequestWithoutFatalErrorIsLeftAlone`, `testCompletedRequestWithFatalErrorIsAnsweredWithAServerError`, `testCompletedRequestWithFatalErrorAndSentHeadersIsOnlyLogged`, `testCompletedRequestWithFatalErrorKeepsBuffersOpenedAfterDiscard`, `testUncompletedRequestWithoutFatalErrorIsAnsweredWithAServerError`)
- `OutputGuardFailureMessageTest.php` — fatal-error type naming and message escaping/truncation (`testFatalErrorTypeIsNamedInTheLog`, `testFailureMessageIsEscapedTruncatedAndKeptOutOfTheErrorLine`, `testFailureMessageIsNotMarkedWhenItIsLoggedWhole`, `testUncompletedRequestWithSentHeadersIsOnlyLogged`)
- `OutputGuardFailureBufferTest.php` — buffer draining/wiping when the request fails (`testFailureDrainsTheBuffersOpenedAboveTheGuard`, `testFailureKeepsTheBuffersOpenedBeforeTheGuard`, `testBufferWipedByPhpIsNotReportedAsClosedEarly`, `testStrayOutputOfAWipedBufferIsStillReported`)
- `OutputGuardFailureReportingTest.php` — mode-specific failure reporting and remaining shutdown edge cases (`testModeLogReportsTheStrayOutputAndTheFailure`, `testModeDiscardReportsOnlyTheFailure`, `testFailedRequestReportsTheUnknownValue`, `testModeOffHandlesNoFailure`, `testGuardNeverStartedHandlesNoFailure`, `testSecondShutdownCallDoesNothing`, `testFailureInsideDiscardIsStillAnsweredWithAServerError`)

For every new file:

- Namespace `Tent\Tests\Service\OutputGuard` (was `Tent\Tests\Service`).
- `require_once __DIR__ . '/../../../../support/loader.php';` (one more `../` than the original's `/../../../support/loader.php`, since the file is now one folder deeper).
- Copy only the `use` statements, class constants, and helper/provider methods (e.g. `buildGuard()`, `setUp()`/`tearDown()`, data providers) that the file's own test methods actually need — do not copy the whole original class body into every new file.
- Delete the original `source/tests/unit/lib/service/OutputGuardTest.php` once every method has moved.

No test logic, assertions, or data provider values change — this is a pure move-and-regroup.

### Step 2 — Verify parity

Run `composer tests:unit` (or, scoped to the new folder, `vendor/bin/phpunit tests/unit/lib/service/OutputGuard`) and confirm the total test and assertion counts for this group match the pre-split baseline (59 test methods across the original file) exactly — no test gained, lost, or silently skipped.

## Files to Change

- `source/tests/unit/lib/service/OutputGuardTest.php` — deleted (content moved out)
- `source/tests/unit/lib/service/OutputGuard/OutputGuardModeTest.php` — new
- `source/tests/unit/lib/service/OutputGuard/OutputGuardBufferTest.php` — new
- `source/tests/unit/lib/service/OutputGuard/OutputGuardExternalCloseTest.php` — new
- `source/tests/unit/lib/service/OutputGuard/OutputGuardShutdownRegistrationTest.php` — new
- `source/tests/unit/lib/service/OutputGuard/OutputGuardFallbackSinkTest.php` — new
- `source/tests/unit/lib/service/OutputGuard/OutputGuardShutdownOutcomeTest.php` — new
- `source/tests/unit/lib/service/OutputGuard/OutputGuardFailureMessageTest.php` — new
- `source/tests/unit/lib/service/OutputGuard/OutputGuardFailureBufferTest.php` — new
- `source/tests/unit/lib/service/OutputGuard/OutputGuardFailureReportingTest.php` — new

## CI Checks

- `source/`: `composer coverage` (CI job: `unit_test`)
- `source/`: `composer lint` (CI job: `checks`) — PSR-12 style on the 9 new files

## Notes

- `OutputGuard`'s shutdown-handler registration (`register_shutdown_function`) is constructor-injected as `shutdownRegistrar`; every test already supplies a fake collecting into a per-test-instance array, so there is no real shutdown handler and no shared/static state across the new files — regrouping methods carries no cross-file ordering risk.
- The issue's own discussion already verified the 9-file sizing (65-150 lines each) against existing sibling files under the same splitting convention elsewhere in the repo (e.g. `CacheStalenessMiddlewareOverlongPathTest.php`, `FileCacheMiddlewareSymmetryTest.php`, `CacheDirCleanerGuardTest.php`).
