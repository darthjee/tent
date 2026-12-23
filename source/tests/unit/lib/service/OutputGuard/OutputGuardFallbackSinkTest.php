<?php

namespace Tent\Tests\Service\OutputGuard;

require_once __DIR__ . '/../../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\Log\Logger;
use Tent\Log\LoggerInstance;
use Tent\Service\OutputGuard;
use Tent\Service\ServerErrorResponder;
use Tent\Tests\Support\Log\CapturingLoggerInstance;

class OutputGuardFallbackSinkTest extends TestCase
{
    private const EARLY_CLOSE_LINE = 'OutputGuard buffer was closed before the response was sent; '
        . 'stray output may have reached the client';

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

    private function lastError(int $type, string $message = 'boom', string $file = '/app/file.php'): array
    {
        return ['type' => $type, 'message' => $message, 'file' => $file, 'line' => 12];
    }

    private function setEnv(?string $value): void
    {
        putenv($value === null ? 'TENT_OUTPUT_GUARD' : "TENT_OUTPUT_GUARD={$value}");
    }
}
