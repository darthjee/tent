<?php

namespace Tent\Tests\Service\OutputGuard;

require_once __DIR__ . '/../../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\Log\Logger;
use Tent\Log\LoggerInstance;
use Tent\Service\OutputGuard;
use Tent\Service\ServerErrorResponder;
use Tent\Tests\Support\Log\CapturingLoggerInstance;

class OutputGuardShutdownRegistrationTest extends TestCase
{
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

    private function setEnv(?string $value): void
    {
        putenv($value === null ? 'TENT_OUTPUT_GUARD' : "TENT_OUTPUT_GUARD={$value}");
    }
}
