<?php

namespace Tent\Tests\Middlewares\CacheStalenessMiddleware;

require_once __DIR__ . '/../../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\Log\Logger;
use Tent\Log\LoggerInstance;
use Tent\Log\NullLoggerInstance;
use Tent\Middlewares\CacheStalenessMiddleware;
use Tent\Tests\Support\Utils\FileSystemUtils;

class CacheStalenessMiddlewareBuildEvictOnTest extends TestCase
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

    public function testBuildDefaultsToEmptyEvictionPolicy()
    {
        $middleware = CacheStalenessMiddleware::build($this->attributes());

        $this->assertTrue($this->evictionPolicy($middleware)->isEmpty());
    }

    public function testBuildParsesEvictOn()
    {
        $middleware = CacheStalenessMiddleware::build($this->attributes(['evictOn' => ['4xx']]));

        $this->assertTrue($this->evictionPolicy($middleware)->evicts(404));
        $this->assertFalse($this->evictionPolicy($middleware)->evicts(500));
    }

    public function testBuildParsesSnakeCaseEvictOn()
    {
        $middleware = CacheStalenessMiddleware::build($this->attributes(['evict_on' => [500]]));

        $this->assertTrue($this->evictionPolicy($middleware)->evicts(500));
    }

    public function testBuildCamelCaseEvictOnWins()
    {
        $middleware = CacheStalenessMiddleware::build(
            $this->attributes(['evictOn' => [404], 'evict_on' => [500]])
        );

        $this->assertTrue($this->evictionPolicy($middleware)->evicts(404));
        $this->assertFalse($this->evictionPolicy($middleware)->evicts(500));
    }

    public function testBuildExplicitEmptyEvictOnNeverEvicts()
    {
        $middleware = CacheStalenessMiddleware::build($this->attributes(['evictOn' => []]));

        $this->assertTrue($this->evictionPolicy($middleware)->isEmpty());
    }

    public function testBuildThrowsWhenEvictOnIsNotAnArray()
    {
        $this->expectException(\InvalidArgumentException::class);

        CacheStalenessMiddleware::build($this->attributes(['evictOn' => '4xx']));
    }

    public function testBuildThrowsWhenEvictOnHasInvalidEntry()
    {
        $this->expectException(\InvalidArgumentException::class);

        CacheStalenessMiddleware::build($this->attributes(['evictOn' => ['abc']]));
    }

    private function attributes(array $extra = []): array
    {
        return array_merge([
            'location' => '/tmp/cache',
            'host' => 'http://api:80',
            'maxAgeSeconds' => 300,
        ], $extra);
    }

    private function evictionPolicy(CacheStalenessMiddleware $middleware)
    {
        $property = (new \ReflectionClass($middleware))->getProperty('evictionPolicy');
        $property->setAccessible(true);
        return $property->getValue($middleware);
    }
}
