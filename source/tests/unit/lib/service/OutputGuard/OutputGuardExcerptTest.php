<?php

namespace Tent\Tests\Service\OutputGuard;

require_once __DIR__ . '/../../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\Log\Logger;
use Tent\Log\LoggerInstance;
use Tent\Service\OutputGuard;
use Tent\Service\ServerErrorResponder;
use Tent\Tests\Support\Log\CapturingLoggerInstance;

class OutputGuardExcerptTest extends TestCase
{
    private const CHUNK_SIZE = 4096;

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
