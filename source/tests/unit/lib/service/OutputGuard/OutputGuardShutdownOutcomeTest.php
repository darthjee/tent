<?php

namespace Tent\Tests\Service\OutputGuard;

require_once __DIR__ . '/../../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\Log\Logger;
use Tent\Log\LoggerInstance;
use Tent\Service\OutputGuard;
use Tent\Service\ServerErrorResponder;
use Tent\Tests\Support\Log\CapturingLoggerInstance;

class OutputGuardShutdownOutcomeTest extends TestCase
{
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
