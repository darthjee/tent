<?php

namespace Tent\Tests\Middlewares\CacheStalenessMiddleware;

require_once __DIR__ . '/../../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\Content\CacheHit;
use Tent\Content\ExcludedHeaderFilter;
use Tent\Content\FileCache;
use Tent\Log\Logger;
use Tent\Log\LoggerInstance;
use Tent\Log\NullLoggerInstance;
use Tent\Middlewares\CacheStalenessMiddleware;
use Tent\Models\FolderLocation;
use Tent\Models\ProcessingRequest;
use Tent\Models\Response;
use Tent\Tests\Support\Utils\FileSystemUtils;

class CacheStalenessMiddlewareBuildSentinelTest extends TestCase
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

    public static function sentinelTtlCases(): array
    {
        // Extra attributes, sentinel age and number of refreshes scheduled.
        return [
            'snake case, within the TTL' => [['sentinel_ttl_seconds' => 300], 200, 0],
            'snake case, over the TTL' => [['sentinel_ttl_seconds' => 300], 400, 1],
            'camel case, within the TTL' => [['sentinelTtlSeconds' => 300], 200, 0],
            'camel case, over the TTL' => [['sentinelTtlSeconds' => 300], 400, 1],
            'numeric string, within the TTL' => [['sentinel_ttl_seconds' => '300'], 200, 0],
            'numeric string, over the TTL' => [['sentinel_ttl_seconds' => '300'], 400, 1],
            'absent, within 60 seconds' => [[], 30, 0],
            'absent, over 60 seconds' => [[], 90, 1],
            'null, over 60 seconds' => [['sentinel_ttl_seconds' => null], 90, 1],
            'max age of zero, within 60 seconds' => [['maxAgeSeconds' => 0], 30, 0],
            'max age of zero, over 60 seconds' => [['maxAgeSeconds' => 0], 90, 1],
            'zero never expires' => [['sentinel_ttl_seconds' => 0], 86400, 0],
            'negative never expires' => [['sentinel_ttl_seconds' => -1], 86400, 0],
            'non numeric never expires' => [['sentinel_ttl_seconds' => 'abc'], 86400, 0],
        ];
    }

    /**
     * @dataProvider sentinelTtlCases
     */
    public function testBuildConfiguresTheSentinelTtl(array $extra, int $sentinelAge, int $expectedRefreshes)
    {
        $middleware = CacheStalenessMiddleware::build(
            $this->attributes(array_merge(['location' => $this->cacheDir], $extra))
        );

        $this->assertSame($expectedRefreshes, $this->refreshesScheduledWithSentinel($middleware, $sentinelAge));
    }

    public function testBuildDatesTheSentinelWithTheRealTime()
    {
        $middleware = CacheStalenessMiddleware::build(
            $this->attributes(['location' => $this->cacheDir])
        );
        [$cache, $response] = $this->serveStaleHit();
        $sentinel = $cache->metaFilePath() . CacheStalenessMiddleware::REFRESH_SENTINEL_SUFFIX;
        $written = null;
        $this->replaceScheduler($middleware, function () use ($sentinel, &$written) {
            $written = file_get_contents($sentinel);
        });
        $before = time();

        $middleware->processResponse($response);

        $this->assertNotNull($written);
        $this->assertTrue(ctype_digit($written));
        $this->assertGreaterThanOrEqual($before, (int) $written);
        $this->assertLessThanOrEqual(time(), (int) $written);
    }

    /**
     * Serves a stale cache hit whose entry has a sentinel of the given age, counting the
     * refreshes scheduled. They are recorded only, never run.
     */
    private function refreshesScheduledWithSentinel(CacheStalenessMiddleware $middleware, int $sentinelAge): int
    {
        $scheduled = 0;
        $this->replaceScheduler($middleware, function () use (&$scheduled) {
            $scheduled++;
        });

        [$cache, $response] = $this->serveStaleHit();
        file_put_contents(
            $cache->metaFilePath() . CacheStalenessMiddleware::REFRESH_SENTINEL_SUFFIX,
            (string) (time() - $sentinelAge)
        );

        $middleware->processResponse($response);

        return $scheduled;
    }

    /**
     * Replaces the scheduler of a built middleware, as `build()` does not expose it.
     */
    private function replaceScheduler(CacheStalenessMiddleware $middleware, callable $scheduler): void
    {
        $property = (new \ReflectionClass($middleware))->getProperty('scheduler');
        $property->setAccessible(true);
        $property->setValue($middleware, $scheduler);
    }

    /**
     * Stores a stale cache entry and marks its response as served from it.
     *
     * @return array The cache entry and the served response.
     */
    private function serveStaleHit(): array
    {
        $request = new ProcessingRequest(['requestPath' => '/users', 'requestMethod' => 'GET']);
        $response = new Response(['body' => 'stale body', 'httpCode' => 200, 'headers' => [], 'request' => $request]);
        $cache = new FileCache($request, new FolderLocation($this->cacheDir));
        $cache->store($response);

        $meta = json_decode(file_get_contents($cache->metaFilePath()), true);
        $meta['timestamp'] = time() - 1000;
        file_put_contents($cache->metaFilePath(), json_encode($meta));

        $request->setResponse($response);
        $request->setCacheHit(new CacheHit($cache, new ExcludedHeaderFilter([])));

        return [$cache, $response];
    }

    private function attributes(array $extra = []): array
    {
        return array_merge([
            'location' => '/tmp/cache',
            'host' => 'http://api:80',
            'maxAgeSeconds' => 300,
        ], $extra);
    }
}
