<?php

namespace Tent\Tests\Service\OutputGuard;

require_once __DIR__ . '/../../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\Log\Logger;
use Tent\Log\LoggerInstance;
use Tent\Service\OutputGuard;
use Tent\Service\ServerErrorResponder;
use Tent\Tests\Support\Log\CapturingLoggerInstance;

class OutputGuardModeTest extends TestCase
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
