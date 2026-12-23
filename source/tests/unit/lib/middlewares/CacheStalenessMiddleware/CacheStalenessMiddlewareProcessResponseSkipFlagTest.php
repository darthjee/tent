<?php

namespace Tent\Tests\Middlewares\CacheStalenessMiddleware;

require_once __DIR__ . '/../../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\Content\CacheHit;
use Tent\Content\ExcludedHeaderFilter;
use Tent\Content\HeaderFilter;
use Tent\Middlewares\CacheStalenessMiddleware;
use Tent\Log\Logger;
use Tent\Log\LoggerInstance;
use Tent\Log\NullLoggerInstance;
use Tent\Models\FolderLocation;
use Tent\Models\ProcessingRequest;
use Tent\Models\Response;
use Tent\Content\FileCache;
use Tent\Http\HttpClientInterface;
use Tent\Tests\Support\Utils\FileSystemUtils;

class CacheStalenessMiddlewareProcessResponseSkipFlagTest extends TestCase
{
    private $cacheDir;
    private $location;

    protected function setUp(): void
    {
        $this->cacheDir = sys_get_temp_dir() . '/cache_staleness_test_' . uniqid();
        mkdir($this->cacheDir);
        $this->location = new FolderLocation($this->cacheDir);
        Logger::setInstance(new NullLoggerInstance());
    }

    protected function tearDown(): void
    {
        FileSystemUtils::removeDirRecursive($this->cacheDir);
        Logger::setInstance(new LoggerInstance());
    }

    public function testNoRefreshScheduledWhenCacheSkippedFlagIsSet()
    {
        $request = $this->buildStaleRequest();
        $request->skipCache();

        $scheduled = 0;
        $middleware = new CacheStalenessMiddleware(
            $this->location,
            300,
            'http://api:80',
            $this->createMock(HttpClientInterface::class),
            function (callable $task) use (&$scheduled) {
                $scheduled++;
                $task();
            }
        );
        $middleware->processResponse($request->response());

        $this->assertSame(0, $scheduled);
        $this->assertEmpty(glob($this->cacheDir . '/*.refreshing'));
        $this->assertEmpty(glob($this->cacheDir . '/**/*.refreshing'));
    }

    public function testNoRefreshNorEvictionWhenCacheSkippedFlagIsSetWithEvictOn()
    {
        $request = $this->buildStaleRequest();
        $request->skipCache();

        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->expects($this->never())->method('request');

        $this->buildEvictingMiddleware($httpClient, ['4xx'])->processResponse($request->response());

        $this->assertTrue((new FileCache($request, $this->location))->exists());
    }

    private function buildStaleRequest(): ProcessingRequest
    {
        $request = $this->buildRequest('/users', 'GET');
        $this->storeCache($request, 'stale body', time() - 1000);
        $this->serveFromCache($request, 'stale body');
        return $request;
    }

    private function buildEvictingMiddleware(HttpClientInterface $httpClient, array $evictOn): CacheStalenessMiddleware
    {
        return new CacheStalenessMiddleware(
            $this->location,
            300,
            'http://api:80',
            $httpClient,
            function (callable $task) {
                $task();
            },
            evictOn: $evictOn
        );
    }

    private function storeCache(ProcessingRequest $request, string $body, int $timestamp): void
    {
        $cache = new FileCache($request, $this->location);
        $cache->store($this->buildResponse($request, $body));
        $this->overrideTimestamp($cache, $timestamp);
    }

    private function overrideTimestamp(FileCache $cache, int $timestamp): void
    {
        $meta = json_decode(file_get_contents($cache->metaFilePath()), true);
        $meta['timestamp'] = $timestamp;
        file_put_contents($cache->metaFilePath(), json_encode($meta));
    }

    private function serveFromCache(
        ProcessingRequest $request,
        string $body,
        ?HeaderFilter $headerFilter = null
    ): void {
        $request->setResponse($this->buildResponse($request, $body));
        $request->setCacheHit(new CacheHit(
            new FileCache($request, $this->location),
            $headerFilter ?? new ExcludedHeaderFilter(ExcludedHeaderFilter::DEFAULT_EXCLUDED_HEADERS)
        ));
    }

    private function buildResponse(ProcessingRequest $request, string $body): Response
    {
        return new Response([
            'body' => $body,
            'httpCode' => 200,
            'headers' => [],
            'request' => $request,
        ]);
    }

    private function buildRequest(string $path, string $method): ProcessingRequest
    {
        return new ProcessingRequest([
            'requestPath' => $path,
            'requestMethod' => $method,
            'headers' => [],
            'query' => '',
        ]);
    }
}
