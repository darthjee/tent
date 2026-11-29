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

    private function buildGuard(
        string $mode = OutputGuard::MODE_DISCARD,
        ?string $invalidValue = null,
        string $logErrors = '1',
        bool $loggerAvailable = true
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
            headersSent: fn (): bool => false,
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
