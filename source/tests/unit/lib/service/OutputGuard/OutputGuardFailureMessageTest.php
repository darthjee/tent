<?php

namespace Tent\Tests\Service\OutputGuard;

require_once __DIR__ . '/../../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\Log\Logger;
use Tent\Log\LoggerInstance;
use Tent\Service\OutputGuard;
use Tent\Service\ServerErrorResponder;
use Tent\Tests\Support\Log\CapturingLoggerInstance;

class OutputGuardFailureMessageTest extends TestCase
{
    private const ENDED_SENT_LINE = 'OutputGuard request ended before the response was sent; '
        . 'headers already sent, response left as is';

    private const FAILED_SENT_LINE = 'OutputGuard request failed: E_ERROR in /app/file.php:12; '
        . 'headers already sent, response left as is';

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
