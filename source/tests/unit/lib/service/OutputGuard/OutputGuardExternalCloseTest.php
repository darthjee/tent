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

    private function lastError(int $type, string $message = 'boom', string $file = '/app/file.php'): array
    {
        return ['type' => $type, 'message' => $message, 'file' => $file, 'line' => 12];
    }

    private function setEnv(?string $value): void
    {
        putenv($value === null ? 'TENT_OUTPUT_GUARD' : "TENT_OUTPUT_GUARD={$value}");
    }
}
