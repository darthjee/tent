<?php

namespace Tent\Tests\Service\OutputGuard;

require_once __DIR__ . '/../../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\Log\Logger;
use Tent\Log\LoggerInstance;
use Tent\Service\OutputGuard;
use Tent\Service\ServerErrorResponder;
use Tent\Tests\Support\Log\CapturingLoggerInstance;

class OutputGuardExternalCloseTest extends TestCase
{
    private const EARLY_CLOSE_LINE = 'OutputGuard buffer was closed before the response was sent; '
        . 'stray output may have reached the client';

    private const SERVER_ERROR_CALLS = [
        ['remove'],
        ['status', 500],
        ['header', 'Content-Type: text/plain'],
        ['header', 'Cache-Control: no-store'],
    ];

    private const ENDED_ANSWERED_LINE = 'OutputGuard request ended before the response was sent; answered 500';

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
