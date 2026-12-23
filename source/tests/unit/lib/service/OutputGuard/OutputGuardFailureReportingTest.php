<?php

namespace Tent\Tests\Service\OutputGuard;

require_once __DIR__ . '/../../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\Log\Logger;
use Tent\Log\LoggerInstance;
use Tent\Service\OutputGuard;
use Tent\Service\ServerErrorResponder;
use Tent\Tests\Support\Log\CapturingLoggerInstance;

class OutputGuardFailureReportingTest extends TestCase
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
