<?php

namespace Tent\Tests\Service\OutputGuard;

require_once __DIR__ . '/../../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\Log\Logger;
use Tent\Log\LoggerInstance;
use Tent\Service\OutputGuard;
use Tent\Service\ServerErrorResponder;
use Tent\Tests\Support\Log\CapturingLoggerInstance;

class OutputGuardFailureBufferTest extends TestCase
{
    private const SERVER_ERROR_CALLS = [
        ['remove'],
        ['status', 500],
        ['header', 'Content-Type: text/plain'],
        ['header', 'Cache-Control: no-store'],
    ];

    private const ENDED_ANSWERED_LINE = 'OutputGuard request ended before the response was sent; answered 500';

    private const FAILED_ANSWERED_LINE = 'OutputGuard request failed: E_ERROR in /app/file.php:12; answered 500';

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
