<?php

namespace Tent\Tests\Service;

require_once __DIR__ . '/../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\Log\Logger;
use Tent\Log\LoggerInstance;
use Tent\Service\OutputGuard;
use Tent\Service\ServerErrorResponder;
use Tent\Tests\Support\Log\CapturingLoggerInstance;

class OutputGuardTest extends TestCase
{
    private const CHUNK_SIZE = 4096;

    private const EARLY_CLOSE_LINE = 'OutputGuard buffer was closed before the response was sent; '
        . 'stray output may have reached the client';

    private const SERVER_ERROR_CALLS = [
        ['remove'],
        ['status', 500],
        ['header', 'Content-Type: text/plain'],
        ['header', 'Cache-Control: no-store'],
    ];

    private const ENDED_ANSWERED_LINE = 'OutputGuard request ended before the response was sent; answered 500';

    private const ENDED_SENT_LINE = 'OutputGuard request ended before the response was sent; '
        . 'headers already sent, response left as is';

    private const FAILED_ANSWERED_LINE = 'OutputGuard request failed: E_ERROR in /app/file.php:12; answered 500';

    private const FAILED_SENT_LINE = 'OutputGuard request failed: E_ERROR in /app/file.php:12; '
        . 'headers already sent, response left as is';

    private const OOM_MESSAGE = 'Allowed memory size of 134217728 bytes exhausted '
        . '(tried to allocate 1048576 bytes)';

    private CapturingLoggerInstance $logger;
    private string|false $previousEnv;
    private int $level;
    private array $registrations = [];
    private array $iniCalls = [];
    private array $responderCalls = [];
    private array $fallbackLines = [];

    protected function setUp(): void
    {
        $this->previousEnv = getenv('TENT_OUTPUT_GUARD');
        $this->logger = new CapturingLoggerInstance();
        Logger::setInstance($this->logger);
        $this->level = ob_get_level();
    }

    protected function tearDown(): void
    {
        $this->setEnv($this->previousEnv === false ? null : $this->previousEnv);
        Logger::setInstance(new LoggerInstance());
    }

    /**
     * @dataProvider environmentProvider
     */
    public function testFromEnvironmentSelectsTheMode(?string $value, OutputGuard $expected)
    {
        $this->setEnv($value);

        $this->assertEquals($expected, OutputGuard::fromEnvironment());
    }

    public function environmentProvider(): array
    {
        $discard = new OutputGuard(OutputGuard::MODE_DISCARD);
        $off = new OutputGuard(OutputGuard::MODE_OFF);
        $log = new OutputGuard(OutputGuard::MODE_LOG);

        return [
            'unset' => [null, $discard],
            'empty' => ['', $discard],
            'whitespace' => ['   ', $discard],
            'off' => ['off', $off],
            'log' => ['log', $log],
            'discard' => ['discard', $discard],
            'upper case' => ['LOG', $log],
            'surrounding whitespace' => [' Off ', $off],
            'unknown' => ['lgo', new OutputGuard(OutputGuard::MODE_DISCARD, 'lgo')],
        ];
    }

    public function testUnknownValueDiscardsAndIsReportedOnlyOnce()
    {
        $this->expectOutputString('');
        $guard = $this->buildGuard(invalidValue: 'lgo');

        $guard->start();
        echo 'stray';
        $guard->discard();
        $guard->discard();

        $this->assertSame($this->level, ob_get_level());
        $this->assertSame(
            [['warn', "unknown TENT_OUTPUT_GUARD value 'lgo', using discard"]],
            $this->logger->lines
        );
    }

    public function testUnknownValueIsEscapedAndTruncated()
    {
        $guard = $this->buildGuard(invalidValue: "a\nb" . str_repeat('c', 300));

        $guard->start();
        $guard->discard();

        $expected = 'a\nb' . str_repeat('c', 197);
        $this->assertSame(
            [['warn', "unknown TENT_OUTPUT_GUARD value '{$expected}', using discard"]],
            $this->logger->lines
        );
    }

    /**
     * @dataProvider validValueProvider
     */
    public function testValidValueIsNotReported(string $value)
    {
        $guard = $this->buildGuard($value);

        $guard->start();
        $guard->discard();

        $this->assertSame([], $this->logger->lines);
    }

    public function validValueProvider(): array
    {
        return [
            'off' => [OutputGuard::MODE_OFF],
            'log' => [OutputGuard::MODE_LOG],
            'discard' => [OutputGuard::MODE_DISCARD],
        ];
    }

    public function testModeOffOpensNoBufferAndSwallowsNothing()
    {
        $this->expectOutputString('stray');
        $guard = $this->buildGuard(OutputGuard::MODE_OFF);

        $guard->start();
        $this->assertSame($this->level, ob_get_level());

        echo 'stray';
        $guard->discard();

        $this->assertSame($this->level, ob_get_level());
        $this->assertSame([], $this->logger->lines);
    }

    public function testDiscardDropsTheContentAndRestoresTheBufferLevel()
    {
        $this->expectOutputString('');
        $guard = $this->buildGuard();

        $guard->start();
        $this->assertSame($this->level + 1, ob_get_level());

        echo 'stray';
        $guard->discard();

        $this->assertSame($this->level, ob_get_level());
    }

    public function testStartTwiceOpensASingleBuffer()
    {
        $this->expectOutputString('');
        $guard = $this->buildGuard();

        $guard->start();
        $guard->start();
        $this->assertSame($this->level + 1, ob_get_level());

        $guard->discard();

        $this->assertSame($this->level, ob_get_level());
    }

    public function testModeLogReportsTheByteCountAndTheExcerpt()
    {
        $this->expectOutputString('');
        $guard = $this->buildGuard(OutputGuard::MODE_LOG);

        $guard->start();
        echo 'stray';
        $guard->discard();

        $this->assertSame($this->level, ob_get_level());
        $this->assertSame($this->discardedLines(5, 'stray'), $this->logger->lines);
    }

    public function testExcerptIsNotMarkedWhenItHoldsTheWholeOutput()
    {
        $guard = $this->buildGuard(OutputGuard::MODE_LOG);

        $guard->start();
        echo str_repeat('a', 200);
        $guard->discard();

        $this->assertSame($this->discardedLines(200, str_repeat('a', 200)), $this->logger->lines);
    }

    public function testExcerptIsCappedAndMarkedAsTruncated()
    {
        $this->expectOutputString('');
        $guard = $this->buildGuard(OutputGuard::MODE_LOG);

        $guard->start();
        echo str_repeat('a', 200) . 'b';
        $guard->discard();

        $this->assertSame(
            $this->discardedLines(201, str_repeat('a', 200) . '…(truncated)'),
            $this->logger->lines
        );
    }

    public function testExcerptEscapesControlCharacters()
    {
        $this->expectOutputString('');
        $guard = $this->buildGuard(OutputGuard::MODE_LOG);

        $guard->start();
        echo "a\nb\rc\td\x00e\x1Bf\x7Fg";
        $guard->discard();

        $this->assertSame(
            $this->discardedLines(13, 'a\nb\rc\td\x00e\x1Bf\x7Fg'),
            $this->logger->lines
        );
        foreach (array_column($this->logger->lines, 1) as $message) {
            $this->assertDoesNotMatchRegularExpression('/[\x00-\x1F\x7F]/', $message);
        }
    }

    /**
     * @dataProvider silentModeProvider
     */
    public function testSilentModesWriteNoLogLine(string $mode, string $output)
    {
        $this->expectOutputString($output);
        $guard = $this->buildGuard($mode);

        $guard->start();
        echo 'stray';
        $guard->discard();

        $this->assertSame($this->level, ob_get_level());
        $this->assertSame([], $this->logger->lines);
    }

    public function silentModeProvider(): array
    {
        return [
            'discard' => [OutputGuard::MODE_DISCARD, ''],
            'off' => [OutputGuard::MODE_OFF, 'stray'],
        ];
    }

    /**
     * @dataProvider validValueProvider
     */
    public function testEmptyBufferWritesNoLogLine(string $mode)
    {
        $this->expectOutputString('');
        $guard = $this->buildGuard($mode);

        $guard->start();
        $guard->discard();

        $this->assertSame($this->level, ob_get_level());
        $this->assertSame([], $this->logger->lines);
    }

    public function testSecondDiscardDoesNothing()
    {
        $this->expectOutputString('');
        $guard = $this->buildGuard(OutputGuard::MODE_LOG);

        $guard->start();
        echo 'stray';
        $guard->discard();
        $guard->discard();

        $this->assertSame($this->level, ob_get_level());
        $this->assertSame($this->discardedLines(5, 'stray'), $this->logger->lines);
    }

    public function testDiscardWithoutStartTouchesNoBuffer()
    {
        $guard = $this->buildGuard(OutputGuard::MODE_LOG);

        $guard->discard();

        $this->assertSame($this->level, ob_get_level());
        $this->assertSame([], $this->logger->lines);
    }

    public function testCaptureDropsEveryChunkAndKeepsOnlyTheExcerpt()
    {
        $this->expectOutputString('');
        $guard = $this->buildGuard(OutputGuard::MODE_LOG);
        $guard->start();

        $results = [
            $guard->capture(str_repeat('a', 150), PHP_OUTPUT_HANDLER_START),
            $guard->capture(str_repeat('b', 250), PHP_OUTPUT_HANDLER_WRITE),
            $guard->capture(str_repeat('c', 300), PHP_OUTPUT_HANDLER_WRITE),
        ];
        $guard->discard();

        $excerpt = str_repeat('a', 150) . str_repeat('b', 50);
        $this->assertSame(['', '', ''], $results);
        $this->assertSame($this->discardedLines(700, $excerpt . '…(truncated)'), $this->logger->lines);
    }

    public function testOutputLargerThanTheChunkSizeIsCountedAndDropped()
    {
        $this->expectOutputString('');
        $guard = $this->buildGuard(OutputGuard::MODE_LOG);

        $guard->start();
        for ($i = 0; $i < 3; $i++) {
            echo str_repeat('x', self::CHUNK_SIZE);
        }
        $buffered = ob_get_length();
        $guard->discard();

        $this->assertLessThan(self::CHUNK_SIZE, $buffered);
        $this->assertSame($this->level, ob_get_level());
        $this->assertSame(
            $this->discardedLines(3 * self::CHUNK_SIZE, str_repeat('x', 200) . '…(truncated)'),
            $this->logger->lines
        );
    }

    public function testNestedBuffersAreUnwoundAndCounted()
    {
        $this->expectOutputString('');
        $guard = $this->buildGuard(OutputGuard::MODE_LOG);

        $guard->start();
        echo 'one,';
        ob_start();
        echo 'two,';
        ob_start();
        echo 'three';
        $guard->discard();

        $this->assertSame($this->level, ob_get_level());
        $this->assertSame($this->discardedLines(13, 'one,two,three'), $this->logger->lines);
    }

    public function testBufferOpenedBeforeStartSurvivesDiscard()
    {
        $this->expectOutputString('');
        $guard = $this->buildGuard();

        ob_start();
        echo 'before';
        $guard->start();
        echo 'stray';
        $guard->discard();

        $this->assertSame($this->level + 1, ob_get_level());
        $this->assertSame('before', ob_get_clean());
    }

    public function testBufferClosedByUserCodeIsReportedAndNoOtherBufferIsTouched()
    {
        $this->expectOutputString('');
        $guard = $this->buildGuard(OutputGuard::MODE_LOG);

        ob_start();
        echo 'before';
        $guard->start();
        ob_end_clean();
        $guard->discard();

        $this->assertSame($this->level + 1, ob_get_level());
        $this->assertSame('before', ob_get_clean());
        $this->assertSame([['warn', self::EARLY_CLOSE_LINE]], $this->logger->lines);
    }

    public function testBufferClosedByUserCodeIsNotReportedInModeDiscard()
    {
        $this->expectOutputString('');
        $guard = $this->buildGuard();

        $guard->start();
        ob_end_clean();
        $guard->discard();

        $this->assertSame($this->level, ob_get_level());
        $this->assertSame([], $this->logger->lines);
    }

    /**
     * @dataProvider unwindProvider
     */
    public function testBufferEndedByUserCodeIsReportedWhenTheRequestSucceeds(callable $unwind)
    {
        $this->expectOutputString('');
        $guard = $this->buildGuard(OutputGuard::MODE_LOG);

        $guard->start();
        $unwind();
        $guard->discard();

        $this->assertSame($this->level, ob_get_level());
        $this->assertSame([['warn', self::EARLY_CLOSE_LINE]], $this->logger->lines);
    }

    /**
     * @dataProvider unwindProvider
     */
    public function testBufferEndedByUserCodeIsReportedWhenTheRequestFails(callable $unwind)
    {
        $this->expectOutputString('Internal Server Error');
        $guard = $this->buildGuard(OutputGuard::MODE_LOG);

        $guard->start();
        $unwind();
        $guard->handleShutdown(null);

        $this->assertSame($this->level, ob_get_level());
        $this->assertSame(self::SERVER_ERROR_CALLS, $this->responderCalls);
        $this->assertSame(
            [['warn', self::EARLY_CLOSE_LINE], ['error', self::ENDED_ANSWERED_LINE]],
            $this->logger->lines
        );
    }

    public function unwindProvider(): array
    {
        return [
            'ob_end_clean' => ['ob_end_clean'],
            'ob_end_flush' => ['ob_end_flush'],
            'ob_get_clean' => ['ob_get_clean'],
        ];
    }

    /**
     * @dataProvider failureProvider
     */
    public function testEarlyCloseIsReportedBeforeTheStrayOutputAndTheFailure(?array $error, array $failureLines)
    {
        $this->expectOutputString('Internal Server Error');
        $guard = $this->buildGuard(OutputGuard::MODE_LOG);

        $guard->start();
        echo 'stray';
        ob_end_clean();
        $guard->handleShutdown($error);

        $this->assertSame(
            [['warn', self::EARLY_CLOSE_LINE], ...$this->discardedLines(5, 'stray'), ...$failureLines],
            $this->logger->lines
        );
    }

    /**
     * @dataProvider failureProvider
     */
    public function testBufferStillInPlaceOnFailureIsNotReportedAsClosedEarly(?array $error, array $failureLines)
    {
        $this->expectOutputString('Internal Server Error');
        $guard = $this->buildGuard(OutputGuard::MODE_LOG);

        $guard->start();
        echo 'stray';
        $guard->handleShutdown($error);

        $this->assertSame($this->level, ob_get_level());
        $this->assertSame(
            [...$this->discardedLines(5, 'stray'), ...$failureLines],
            $this->logger->lines
        );
    }

    public function failureProvider(): array
    {
        return [
            'exit or swallowed throwable' => [null, [['error', self::ENDED_ANSWERED_LINE]]],
            'fatal error' => [
                $this->lastError(E_ERROR),
                [['error', self::FAILED_ANSWERED_LINE], ['debug', 'OutputGuard failure message: boom']],
            ],
            'out of memory error' => [
                $this->lastError(E_ERROR, self::OOM_MESSAGE),
                [
                    ['error', self::FAILED_ANSWERED_LINE],
                    ['debug', 'OutputGuard failure message: ' . self::OOM_MESSAGE],
                ],
            ],
        ];
    }

    public function testEarlyCloseIsReportedOnFailureWhenTheHeadersWereSent()
    {
        $this->expectOutputString('');
        $guard = $this->buildGuard(OutputGuard::MODE_LOG, headersSent: true);

        $guard->start();
        ob_end_flush();
        $guard->handleShutdown($this->lastError(E_ERROR));

        $this->assertSame([], $this->responderCalls);
        $this->assertSame(
            [
                ['warn', self::EARLY_CLOSE_LINE],
                ['error', self::FAILED_SENT_LINE],
                ['debug', 'OutputGuard failure message: boom'],
            ],
            $this->logger->lines
        );
    }

    public function testUnwoundBufferIsNotReportedOnFailureInModeDiscard()
    {
        $this->expectOutputString('Internal Server Error');
        $guard = $this->buildGuard();

        $guard->start();
        echo 'stray';
        ob_end_clean();
        $guard->handleShutdown(null);

        $this->assertSame([['error', self::ENDED_ANSWERED_LINE]], $this->logger->lines);
    }

    public function testModeOffNeverReportsAnEarlyClose()
    {
        $guard = $this->buildGuard(OutputGuard::MODE_OFF);

        $guard->start();
        $guard->capture('', PHP_OUTPUT_HANDLER_FINAL);
        $guard->discard();
        $guard->handleShutdown($this->lastError(E_ERROR));

        $this->assertSame($this->level, ob_get_level());
        $this->assertSame([], $this->logger->lines);
    }

    /**
     * @dataProvider keptBufferProvider
     */
    public function testBufferKeptByTheGuardIsNotReportedAsClosedEarly(callable $operation)
    {
        $this->expectOutputString('Internal Server Error');
        $guard = $this->buildGuard(OutputGuard::MODE_LOG);

        $guard->start();
        echo 'stray';
        $operation();
        $unwound = $this->wasUnwoundExternally($guard);
        $guard->handleShutdown(null);

        $this->assertFalse($unwound);
        $this->assertSame(
            [...$this->discardedLines(5, 'stray'), ['error', self::ENDED_ANSWERED_LINE]],
            $this->logger->lines
        );
    }

    public function keptBufferProvider(): array
    {
        return [
            'ob_clean' => ['ob_clean'],
            'ob_flush' => ['ob_flush'],
            'a buffer above the guard ended' => [
                static function (): void {
                    ob_start();
                    ob_end_flush();
                },
            ],
        ];
    }

    public function testGuardClosingItsBufferOnSuccessIsNotTakenForAnExternalUnwind()
    {
        $this->expectOutputString('Internal Server Error');
        $guard = $this->buildGuard(OutputGuard::MODE_LOG);

        $guard->start();
        ob_start();
        $guard->discard();
        $guard->handleShutdown($this->lastError(E_ERROR));

        $this->assertFalse($this->wasUnwoundExternally($guard));
        $this->assertSame(
            [['error', self::FAILED_ANSWERED_LINE], ['debug', 'OutputGuard failure message: boom']],
            $this->logger->lines
        );
    }

    public function testGuardClosingItsBufferOnFailureIsNotTakenForAnExternalUnwind()
    {
        $this->expectOutputString('Internal Server Error');
        $guard = $this->buildGuard(OutputGuard::MODE_LOG);

        $guard->start();
        ob_start();
        $guard->handleShutdown(null);

        $this->assertFalse($this->wasUnwoundExternally($guard));
        $this->assertSame([['error', self::ENDED_ANSWERED_LINE]], $this->logger->lines);
    }

    public function testDiscardAfterCloseKeepsLaterOutputAndBuffers()
    {
        $this->expectOutputString('partial body');
        $guard = $this->buildGuard(OutputGuard::MODE_LOG);

        $guard->start();
        $guard->discard();
        echo 'partial body';
        ob_start();
        echo 'later';
        $guard->discard();

        $this->assertSame($this->level + 1, ob_get_level());
        $this->assertSame('later', ob_get_clean());
        $this->assertSame([], $this->logger->lines);
    }

    /**
     * @dataProvider guardingModeProvider
     */
    public function testStartRegistersOneShutdownHandlerAndHidesErrors(string $mode)
    {
        $guard = $this->buildGuard($mode);

        $guard->start();
        $guard->discard();

        $this->assertCount(1, $this->registrations);
        $this->assertIsCallable($this->registrations[0]);
        $this->assertSame([['display_errors', '0']], $this->iniCalls);
    }

    public function guardingModeProvider(): array
    {
        return [
            'discard' => [OutputGuard::MODE_DISCARD],
            'log' => [OutputGuard::MODE_LOG],
        ];
    }

    /**
     * @dataProvider disabledLogErrorsProvider
     */
    public function testStartTurnsErrorLoggingOnWhenItWasOff(string $mode, string $logErrors)
    {
        $guard = $this->buildGuard($mode, logErrors: $logErrors);

        $guard->start();
        $guard->discard();

        $this->assertSame([['display_errors', '0'], ['log_errors', '1']], $this->iniCalls);
    }

    public function disabledLogErrorsProvider(): array
    {
        return [
            'discard, empty' => [OutputGuard::MODE_DISCARD, ''],
            'discard, zero' => [OutputGuard::MODE_DISCARD, '0'],
            'log, empty' => [OutputGuard::MODE_LOG, ''],
            'log, zero' => [OutputGuard::MODE_LOG, '0'],
        ];
    }

    /**
     * @dataProvider enabledLogErrorsProvider
     */
    public function testStartKeepsErrorLoggingWhenItWasOn(string $mode, string $logErrors)
    {
        $guard = $this->buildGuard($mode, logErrors: $logErrors);

        $guard->start();
        $guard->discard();

        $this->assertSame([['display_errors', '0']], $this->iniCalls);
    }

    public function enabledLogErrorsProvider(): array
    {
        return [
            'discard, one' => [OutputGuard::MODE_DISCARD, '1'],
            'discard, On' => [OutputGuard::MODE_DISCARD, 'On'],
            'log, one' => [OutputGuard::MODE_LOG, '1'],
            'log, On' => [OutputGuard::MODE_LOG, 'On'],
        ];
    }

    public function testStartTwiceRegistersASingleShutdownHandler()
    {
        $guard = $this->buildGuard();

        $guard->start();
        $guard->start();
        $level = ob_get_level();
        $guard->discard();

        $this->assertSame($this->level + 1, $level);
        $this->assertCount(1, $this->registrations);
        $this->assertSame([['display_errors', '0']], $this->iniCalls);
    }

    public function testModeOffRegistersNothingAndKeepsTheIniSettings()
    {
        $guard = $this->buildGuard(OutputGuard::MODE_OFF, logErrors: '0');

        $guard->start();

        $this->assertSame($this->level, ob_get_level());
        $this->assertSame([], $this->registrations);
        $this->assertSame([], $this->iniCalls);
    }

    public function testStrayOutputGoesToTheFallbackSinkWhenLoggerIsNotLoaded()
    {
        $this->expectOutputString('');
        $guard = $this->buildGuard(OutputGuard::MODE_LOG, loggerAvailable: false);

        $guard->start();
        echo 'stray';
        $guard->discard();

        $this->assertSame(
            [
                '[WARN] OutputGuard discarded 5 bytes of stray output before the response was sent',
                '[DEBUG] OutputGuard stray output excerpt: stray',
            ],
            $this->fallbackLines
        );
        $this->assertSame([], $this->logger->lines);
    }

    public function testEarlyCloseAndUnknownValueGoToTheFallbackSinkWhenLoggerIsNotLoaded()
    {
        $guard = $this->buildGuard(OutputGuard::MODE_LOG, invalidValue: 'lgo', loggerAvailable: false);

        $guard->start();
        ob_end_clean();
        $guard->discard();

        $this->assertSame(
            [
                '[WARN] ' . self::EARLY_CLOSE_LINE,
                "[WARN] unknown TENT_OUTPUT_GUARD value 'lgo', using discard",
            ],
            $this->fallbackLines
        );
        $this->assertSame([], $this->logger->lines);
    }

    public function testRegisteredHandlerAnswersAnUncompletedRequest()
    {
        $this->expectOutputString('Internal Server Error');
        $guard = $this->buildGuard();

        $guard->start();
        error_clear_last();
        ($this->registrations[0])();

        $this->assertSame($this->level, ob_get_level());
        $this->assertSame(self::SERVER_ERROR_CALLS, $this->responderCalls);
        $this->assertSame([['error', self::ENDED_ANSWERED_LINE]], $this->logger->lines);
    }

    /**
     * @dataProvider successErrorProvider
     */
    public function testCompletedRequestWithoutFatalErrorIsLeftAlone(string $mode, ?int $type)
    {
        $this->expectOutputString('body');
        $guard = $this->buildGuard($mode);

        $guard->start();
        $guard->discard();
        echo 'body';
        $guard->handleShutdown($type === null ? null : $this->lastError($type));

        $this->assertSame($this->level, ob_get_level());
        $this->assertSame([], $this->responderCalls);
        $this->assertSame([], $this->logger->lines);
    }

    public function successErrorProvider(): array
    {
        return [
            'discard, no error' => [OutputGuard::MODE_DISCARD, null],
            'discard, warning' => [OutputGuard::MODE_DISCARD, E_WARNING],
            'log, no error' => [OutputGuard::MODE_LOG, null],
            'log, warning' => [OutputGuard::MODE_LOG, E_WARNING],
            'log, notice' => [OutputGuard::MODE_LOG, E_NOTICE],
            'log, deprecation' => [OutputGuard::MODE_LOG, E_DEPRECATED],
            'log, user warning' => [OutputGuard::MODE_LOG, E_USER_WARNING],
        ];
    }

    public function testCompletedRequestWithFatalErrorIsAnsweredWithAServerError()
    {
        $this->expectOutputString('Internal Server Error');
        $guard = $this->buildGuard();

        $guard->start();
        $guard->discard();
        $guard->handleShutdown($this->lastError(E_ERROR));

        $this->assertSame($this->level, ob_get_level());
        $this->assertSame(self::SERVER_ERROR_CALLS, $this->responderCalls);
        $this->assertSame(
            [['error', self::FAILED_ANSWERED_LINE], ['debug', 'OutputGuard failure message: boom']],
            $this->logger->lines
        );
    }

    public function testCompletedRequestWithFatalErrorAndSentHeadersIsOnlyLogged()
    {
        $this->expectOutputString('');
        $guard = $this->buildGuard(headersSent: true);

        $guard->start();
        $guard->discard();
        $guard->handleShutdown($this->lastError(E_ERROR));

        $this->assertSame([], $this->responderCalls);
        $this->assertSame(
            [['error', self::FAILED_SENT_LINE], ['debug', 'OutputGuard failure message: boom']],
            $this->logger->lines
        );
    }

    public function testCompletedRequestWithFatalErrorKeepsBuffersOpenedAfterDiscard()
    {
        $this->expectOutputString('');
        $guard = $this->buildGuard();

        $guard->start();
        $guard->discard();
        ob_start();
        $guard->handleShutdown($this->lastError(E_ERROR));

        $this->assertSame($this->level + 1, ob_get_level());
        $this->assertSame('Internal Server Error', ob_get_clean());
    }

    /**
     * @dataProvider uncompletedErrorProvider
     */
    public function testUncompletedRequestWithoutFatalErrorIsAnsweredWithAServerError(?int $type)
    {
        $this->expectOutputString('Internal Server Error');
        $guard = $this->buildGuard();

        $guard->start();
        $guard->handleShutdown($type === null ? null : $this->lastError($type));

        $this->assertSame($this->level, ob_get_level());
        $this->assertSame(self::SERVER_ERROR_CALLS, $this->responderCalls);
        $this->assertSame([['error', self::ENDED_ANSWERED_LINE]], $this->logger->lines);
    }

    public function uncompletedErrorProvider(): array
    {
        return [
            'no error' => [null],
            'leftover warning' => [E_WARNING],
        ];
    }

    /**
     * @dataProvider fatalErrorProvider
     */
    public function testFatalErrorTypeIsNamedInTheLog(int $type, string $name)
    {
        $this->expectOutputString('Internal Server Error');
        $guard = $this->buildGuard();

        $guard->start();
        $guard->handleShutdown($this->lastError($type));

        $this->assertSame(
            [
                ['error', "OutputGuard request failed: {$name} in /app/file.php:12; answered 500"],
                ['debug', 'OutputGuard failure message: boom'],
            ],
            $this->logger->lines
        );
    }

    public function fatalErrorProvider(): array
    {
        return [
            'E_ERROR' => [E_ERROR, 'E_ERROR'],
            'E_PARSE' => [E_PARSE, 'E_PARSE'],
            'E_CORE_ERROR' => [E_CORE_ERROR, 'E_CORE_ERROR'],
            'E_COMPILE_ERROR' => [E_COMPILE_ERROR, 'E_COMPILE_ERROR'],
            'E_USER_ERROR' => [E_USER_ERROR, 'E_USER_ERROR'],
            'E_RECOVERABLE_ERROR' => [E_RECOVERABLE_ERROR, 'E_RECOVERABLE_ERROR'],
        ];
    }

    public function testFailureMessageIsEscapedTruncatedAndKeptOutOfTheErrorLine()
    {
        $this->expectOutputString('Internal Server Error');
        $guard = $this->buildGuard();
        $error = $this->lastError(E_ERROR, "Uncaught Exception: secret\n" . str_repeat('a', 300), "/app/a\nb.php");

        $guard->start();
        $guard->handleShutdown($error);

        $this->assertSame(
            [
                ['error', 'OutputGuard request failed: E_ERROR in /app/a\nb.php:12; answered 500'],
                [
                    'debug',
                    'OutputGuard failure message: Uncaught Exception: secret\n'
                        . str_repeat('a', 173) . '…(truncated)',
                ],
            ],
            $this->logger->lines
        );
    }

    public function testFailureMessageIsNotMarkedWhenItIsLoggedWhole()
    {
        $this->expectOutputString('Internal Server Error');
        $guard = $this->buildGuard();

        $guard->start();
        $guard->handleShutdown($this->lastError(E_ERROR, str_repeat('a', 200)));

        $this->assertSame(
            ['debug', 'OutputGuard failure message: ' . str_repeat('a', 200)],
            $this->logger->lines[1]
        );
    }

    /**
     * @dataProvider sentHeadersProvider
     */
    public function testUncompletedRequestWithSentHeadersIsOnlyLogged(?int $type, array $lines)
    {
        $this->expectOutputString('');
        $guard = $this->buildGuard(headersSent: true);

        $guard->start();
        echo 'stray';
        $guard->handleShutdown($type === null ? null : $this->lastError($type));

        $this->assertSame($this->level, ob_get_level());
        $this->assertSame([], $this->responderCalls);
        $this->assertSame($lines, $this->logger->lines);
    }

    public function sentHeadersProvider(): array
    {
        return [
            'no error' => [null, [['error', self::ENDED_SENT_LINE]]],
            'fatal error' => [
                E_ERROR,
                [['error', self::FAILED_SENT_LINE], ['debug', 'OutputGuard failure message: boom']],
            ],
        ];
    }

    public function testFailureDrainsTheBuffersOpenedAboveTheGuard()
    {
        $this->expectOutputString('Internal Server Error');
        $guard = $this->buildGuard(OutputGuard::MODE_LOG);

        $guard->start();
        echo 'one,';
        ob_start();
        echo 'two,';
        ob_start();
        echo 'three';
        $guard->handleShutdown(null);

        $this->assertSame($this->level, ob_get_level());
        $this->assertSame(
            [...$this->discardedLines(13, 'one,two,three'), ['error', self::ENDED_ANSWERED_LINE]],
            $this->logger->lines
        );
    }

    public function testFailureKeepsTheBuffersOpenedBeforeTheGuard()
    {
        $this->expectOutputString('');
        $guard = $this->buildGuard();

        ob_start();
        echo 'before,';
        $guard->start();
        echo 'stray';
        $guard->handleShutdown(null);

        $this->assertSame($this->level + 1, ob_get_level());
        $this->assertSame('before,Internal Server Error', ob_get_clean());
    }

    public function testBufferWipedByPhpIsNotReportedAsClosedEarly()
    {
        $this->expectOutputString('Internal Server Error');
        $guard = $this->buildGuard(OutputGuard::MODE_LOG);

        $guard->start();
        $this->wipeBuffer($guard);
        $guard->handleShutdown($this->lastError(E_ERROR));

        $this->assertSame($this->level, ob_get_level());
        $this->assertSame(self::SERVER_ERROR_CALLS, $this->responderCalls);
        $this->assertSame(
            [['error', self::FAILED_ANSWERED_LINE], ['debug', 'OutputGuard failure message: boom']],
            $this->logger->lines
        );
    }

    public function testStrayOutputOfAWipedBufferIsStillReported()
    {
        $this->expectOutputString('Internal Server Error');
        $guard = $this->buildGuard(OutputGuard::MODE_LOG);

        $guard->start();
        echo 'stray';
        $this->wipeBuffer($guard);
        $guard->handleShutdown(null);

        $this->assertSame(
            [...$this->discardedLines(5, 'stray'), ['error', self::ENDED_ANSWERED_LINE]],
            $this->logger->lines
        );
    }

    public function testModeLogReportsTheStrayOutputAndTheFailure()
    {
        $this->expectOutputString('Internal Server Error');
        $guard = $this->buildGuard(OutputGuard::MODE_LOG);

        $guard->start();
        echo 'stray';
        $guard->handleShutdown($this->lastError(E_ERROR));

        $this->assertSame(
            [
                ...$this->discardedLines(5, 'stray'),
                ['error', self::FAILED_ANSWERED_LINE],
                ['debug', 'OutputGuard failure message: boom'],
            ],
            $this->logger->lines
        );
    }

    public function testModeDiscardReportsOnlyTheFailure()
    {
        $this->expectOutputString('Internal Server Error');
        $guard = $this->buildGuard();

        $guard->start();
        echo 'stray';
        $guard->handleShutdown($this->lastError(E_ERROR));

        $this->assertSame(
            [['error', self::FAILED_ANSWERED_LINE], ['debug', 'OutputGuard failure message: boom']],
            $this->logger->lines
        );
    }

    public function testFailedRequestReportsTheUnknownValue()
    {
        $this->expectOutputString('Internal Server Error');
        $guard = $this->buildGuard(invalidValue: 'lgo');

        $guard->start();
        $guard->handleShutdown(null);

        $this->assertSame(
            [
                ['warn', "unknown TENT_OUTPUT_GUARD value 'lgo', using discard"],
                ['error', self::ENDED_ANSWERED_LINE],
            ],
            $this->logger->lines
        );
    }

    public function testModeOffHandlesNoFailure()
    {
        $this->expectOutputString('stray');
        $guard = $this->buildGuard(OutputGuard::MODE_OFF);

        $guard->start();
        echo 'stray';
        $guard->handleShutdown($this->lastError(E_ERROR));

        $this->assertSame($this->level, ob_get_level());
        $this->assertSame([], $this->responderCalls);
        $this->assertSame([], $this->logger->lines);
    }

    public function testGuardNeverStartedHandlesNoFailure()
    {
        $this->expectOutputString('');
        $guard = $this->buildGuard(OutputGuard::MODE_LOG);

        $guard->handleShutdown($this->lastError(E_ERROR));

        $this->assertSame($this->level, ob_get_level());
        $this->assertSame([], $this->responderCalls);
        $this->assertSame([], $this->logger->lines);
    }

    public function testSecondShutdownCallDoesNothing()
    {
        $this->expectOutputString('Internal Server Error');
        $guard = $this->buildGuard();

        $guard->start();
        $guard->handleShutdown(null);
        $guard->handleShutdown($this->lastError(E_ERROR));

        $this->assertSame(self::SERVER_ERROR_CALLS, $this->responderCalls);
        $this->assertSame([['error', self::ENDED_ANSWERED_LINE]], $this->logger->lines);
    }

    public function testFailureInsideDiscardIsStillAnsweredWithAServerError()
    {
        $this->expectOutputString('Internal Server Error');
        $failures = 1;
        $guard = new OutputGuard(
            OutputGuard::MODE_LOG,
            shutdownRegistrar: static function (): void {
            },
            iniGet: static fn (): string => '1',
            iniSet: static function (): void {
            },
            headersSent: static fn (): bool => false,
            responder: $this->buildResponder(),
            loggerAvailable: static fn (): bool => false,
            fallbackLog: function (string $line) use (&$failures): void {
                if ($failures-- > 0) {
                    throw new \RuntimeException('log failure');
                }
                $this->fallbackLines[] = $line;
            }
        );

        $guard->start();
        echo 'stray';
        try {
            $guard->discard();
            $this->fail('discard() should have thrown');
        } catch (\RuntimeException $exception) {
            $guard->handleShutdown(null);
        }

        $this->assertSame(self::SERVER_ERROR_CALLS, $this->responderCalls);
        $this->assertContains('[ERROR] ' . self::ENDED_ANSWERED_LINE, $this->fallbackLines);
        $this->assertNotContains('[WARN] ' . self::EARLY_CLOSE_LINE, $this->fallbackLines);
    }

    public function testFailureLinesGoToTheFallbackSinkWhenLoggerIsNotLoaded()
    {
        $this->expectOutputString('Internal Server Error');
        $guard = $this->buildGuard(loggerAvailable: false);

        $guard->start();
        $guard->handleShutdown($this->lastError(E_ERROR));

        $this->assertSame(
            ['[ERROR] ' . self::FAILED_ANSWERED_LINE, '[DEBUG] OutputGuard failure message: boom'],
            $this->fallbackLines
        );
        $this->assertSame([], $this->logger->lines);
    }

    private function buildGuard(
        string $mode = OutputGuard::MODE_DISCARD,
        ?string $invalidValue = null,
        string $logErrors = '1',
        bool $loggerAvailable = true,
        bool $headersSent = false
    ): OutputGuard {
        return new OutputGuard(
            $mode,
            $invalidValue,
            shutdownRegistrar: function (callable $handler): void {
                $this->registrations[] = $handler;
            },
            iniGet: fn (string $name): string => $name === 'log_errors' ? $logErrors : '',
            iniSet: function (string $name, string $value): void {
                $this->iniCalls[] = [$name, $value];
            },
            headersSent: fn (): bool => $headersSent,
            responder: $this->buildResponder(),
            loggerAvailable: fn (): bool => $loggerAvailable,
            fallbackLog: function (string $line): void {
                $this->fallbackLines[] = $line;
            }
        );
    }

    private function buildResponder(): ServerErrorResponder
    {
        return new ServerErrorResponder(
            function (): void {
                $this->responderCalls[] = ['remove'];
            },
            function (int $code): void {
                $this->responderCalls[] = ['status', $code];
            },
            function (string $line): void {
                $this->responderCalls[] = ['header', $line];
            }
        );
    }

    /**
     * Simulates PHP wiping the guard's buffer after running out of memory, which
     * never hands PHP_OUTPUT_HANDLER_FINAL to the guard. Ending a buffer from a
     * test always does, so what the guard recorded is reset afterwards.
     */
    private function wipeBuffer(OutputGuard $guard): void
    {
        ob_end_clean();
        $this->unwoundProperty()->setValue($guard, false);
    }

    private function wasUnwoundExternally(OutputGuard $guard): bool
    {
        return $this->unwoundProperty()->getValue($guard);
    }

    private function unwoundProperty(): \ReflectionProperty
    {
        return new \ReflectionProperty(OutputGuard::class, 'unwoundExternally');
    }

    private function lastError(int $type, string $message = 'boom', string $file = '/app/file.php'): array
    {
        return ['type' => $type, 'message' => $message, 'file' => $file, 'line' => 12];
    }

    private function discardedLines(int $bytes, string $excerpt): array
    {
        return [
            ['warn', "OutputGuard discarded {$bytes} bytes of stray output before the response was sent"],
            ['debug', 'OutputGuard stray output excerpt: ' . $excerpt],
        ];
    }

    private function setEnv(?string $value): void
    {
        putenv($value === null ? 'TENT_OUTPUT_GUARD' : "TENT_OUTPUT_GUARD={$value}");
    }
}
