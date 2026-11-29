<?php

namespace Tent\Tests\Service;

require_once __DIR__ . '/../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\Service\ServerErrorResponder;

class ServerErrorResponderTest extends TestCase
{
    private array $calls = [];

    public function testRespondEmitsTheServerErrorInOrder()
    {
        $this->expectOutputString('Internal Server Error');

        $this->buildResponder()->respond();

        $this->assertSame(
            [
                ['remove'],
                ['status', 500],
                ['header', 'Content-Type: text/plain'],
                ['header', 'Cache-Control: no-store'],
            ],
            $this->calls
        );
    }

    public function testDefaultsAllowBuildingWithoutArguments()
    {
        $this->assertInstanceOf(ServerErrorResponder::class, new ServerErrorResponder());
    }

    private function buildResponder(): ServerErrorResponder
    {
        return new ServerErrorResponder(
            function (): void {
                $this->calls[] = ['remove'];
            },
            function (int $code): void {
                $this->calls[] = ['status', $code];
            },
            function (string $line): void {
                $this->calls[] = ['header', $line];
            }
        );
    }
}
