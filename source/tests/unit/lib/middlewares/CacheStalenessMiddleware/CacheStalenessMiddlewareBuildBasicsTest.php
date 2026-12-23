<?php

namespace Tent\Tests\Middlewares\CacheStalenessMiddleware;

require_once __DIR__ . '/../../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\Log\Logger;
use Tent\Log\LoggerInstance;
use Tent\Log\NullLoggerInstance;
use Tent\Middlewares\CacheStalenessMiddleware;
use Tent\Tests\Support\Utils\FileSystemUtils;

class CacheStalenessMiddlewareBuildBasicsTest extends TestCase
{
    private string $cacheDir;

    protected function setUp(): void
    {
        $this->cacheDir = sys_get_temp_dir() . '/cache_staleness_build_test_' . uniqid();
        Logger::setInstance(new NullLoggerInstance());
    }

    protected function tearDown(): void
    {
        FileSystemUtils::removeDirRecursive($this->cacheDir);
        Logger::setInstance(new LoggerInstance());
    }

    public function testBuildReturnsInstance()
    {
        $middleware = CacheStalenessMiddleware::build([
            'location' => '/tmp/cache',
            'host' => 'http://api:80',
            'maxAgeSeconds' => 300,
        ]);

        $this->assertInstanceOf(CacheStalenessMiddleware::class, $middleware);
    }

    public function testBuildParsesMaxAgeSeconds()
    {
        $middleware = CacheStalenessMiddleware::build([
            'location' => '/tmp/cache',
            'host' => 'http://api:80',
            'maxAgeSeconds' => 300,
        ]);

        $reflection = new \ReflectionClass($middleware);
        $prop = $reflection->getProperty('maxAgeSeconds');
        $prop->setAccessible(true);

        $this->assertSame(300, $prop->getValue($middleware));
    }

    public function testBuildParsesSnakeCaseMaxAgeSeconds()
    {
        $middleware = CacheStalenessMiddleware::build([
            'location' => '/tmp/cache',
            'host' => 'http://api:80',
            'max_age_seconds' => 120,
        ]);

        $reflection = new \ReflectionClass($middleware);
        $prop = $reflection->getProperty('maxAgeSeconds');
        $prop->setAccessible(true);

        $this->assertSame(120, $prop->getValue($middleware));
    }

    public function testBuildParsesHost()
    {
        $middleware = CacheStalenessMiddleware::build([
            'location' => '/tmp/cache',
            'host' => 'http://api:80',
            'maxAgeSeconds' => 300,
        ]);

        $reflection = new \ReflectionClass($middleware);
        $prop = $reflection->getProperty('host');
        $prop->setAccessible(true);

        $this->assertEquals('http://api:80', $prop->getValue($middleware));
    }

    public function testBuildDefaultsMaxAgeSecondsToZero()
    {
        $middleware = CacheStalenessMiddleware::build([
            'location' => '/tmp/cache',
            'host' => 'http://api:80',
        ]);

        $reflection = new \ReflectionClass($middleware);
        $prop = $reflection->getProperty('maxAgeSeconds');
        $prop->setAccessible(true);

        $this->assertSame(0, $prop->getValue($middleware));
    }
}
