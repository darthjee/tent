<?php

namespace Tent\Tests\RequestHandlers\DefaultProxyRequestHandler;

require_once __DIR__ . '/../../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\RequestHandlers\DefaultProxyRequestHandler;
use Tent\Log\Logger;
use Tent\Log\LoggerInstance;
use Tent\Log\NullLoggerInstance;

class DefaultProxyRequestHandlerBuildTimeoutTest extends TestCase
{
    protected function setUp(): void
    {
        Logger::setInstance(new NullLoggerInstance());
    }

    protected function tearDown(): void
    {
        Logger::setInstance(new LoggerInstance());
    }

    public function testBuildAcceptsValidTimeouts()
    {
        $handler = DefaultProxyRequestHandler::build([
            'host' => 'http://api.com',
            'cache' => false,
            'connect_timeout' => 0,
            'timeout' => 10
        ]);
        $this->assertInstanceOf(DefaultProxyRequestHandler::class, $handler);
    }

    /**
     * @dataProvider invalidTimeoutProvider
     */
    public function testBuildRejectsInvalidTimeouts(string $key, $value)
    {
        $this->expectException(\InvalidArgumentException::class);
        DefaultProxyRequestHandler::build(['host' => 'http://api.com', 'cache' => false, $key => $value]);
    }

    public static function invalidTimeoutProvider(): array
    {
        $cases = [];
        foreach (['connect_timeout', 'timeout'] as $key) {
            foreach ([-1, 'abc', 2.5] as $value) {
                $cases["$key " . var_export($value, true)] = [$key, $value];
            }
        }
        return $cases;
    }
}
