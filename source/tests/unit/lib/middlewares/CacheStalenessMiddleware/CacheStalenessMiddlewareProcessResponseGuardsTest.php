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
use Tent\Models\Request;
use Tent\Models\Response;
use Tent\Content\FileCache;
use Tent\Http\HttpClientInterface;
use Tent\Tests\Support\Utils\FileSystemUtils;

class CacheStalenessMiddlewareProcessResponseGuardsTest extends TestCase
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

    public function testNoRefreshWithoutCacheHitMarker()
    {
        $request = $this->buildRequest('/users', 'GET');
        $this->storeCache($request, 'stale body', time() - 1000);
        $response = $this->buildResponse($request, 'other body');
        $request->setResponse($response);

        $result = $this->buildNeverRefreshingMiddleware()->processResponse($response);

        $this->assertSame($response, $result);
    }

    public function testNoRefreshWhenRequestIsNotAProcessingRequest()
    {
        $this->storeCache($this->buildRequest('/users', 'GET'), 'stale body', time() - 1000);
        $response = new Response([
            'body' => 'stale body',
            'request' => new Request(['requestPath' => '/users', 'requestMethod' => 'GET']),
        ]);

        $result = $this->buildNeverRefreshingMiddleware()->processResponse($response);

        $this->assertSame($response, $result);
    }

    public function testNoRefreshWhenResponseHasNoRequest()
    {
        $response = new Response(['body' => 'some body']);

        $result = $this->buildNeverRefreshingMiddleware()->processResponse($response);

        $this->assertSame($response, $result);
    }

    public function testProcessRequestIsAPassThrough()
    {
        $request = $this->buildStaleRequest();
        $response = $request->response();

        $result = $this->buildNeverRefreshingMiddleware()->processRequest($request);

        $this->assertSame($request, $result);
        $this->assertSame($response, $result->response());
    }

    public function testFreshCacheDoesNotTriggerRefresh()
    {
        $request = $this->buildRequest('/users', 'GET');
        $this->storeCache($request, 'cached body', time());
        $this->serveFromCache($request, 'cached body');

        $result = $this->buildNeverRefreshingMiddleware()->processResponse($request->response());

        $this->assertSame('cached body', $result->body());
    }

    public function testNoRefreshTriggeredWhenCacheHasNoTimestamp()
    {
        $request = $this->buildRequest('/users', 'GET');
        $this->storeCacheWithoutTimestamp($request, 'cached body');
        $this->serveFromCache($request, 'cached body');

        $this->buildNeverRefreshingMiddleware()->processResponse($request->response());
    }

    private function buildStaleRequest(): ProcessingRequest
    {
        $request = $this->buildRequest('/users', 'GET');
        $this->storeCache($request, 'stale body', time() - 1000);
        $this->serveFromCache($request, 'stale body');
        return $request;
    }

    private function buildNeverRefreshingMiddleware(): CacheStalenessMiddleware
    {
        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->expects($this->never())->method('request');

        return $this->buildMiddleware($httpClient, 300);
    }

    private function buildMiddleware(HttpClientInterface $httpClient, int $maxAgeSeconds): CacheStalenessMiddleware
    {
        return new CacheStalenessMiddleware(
            $this->location,
            $maxAgeSeconds,
            'http://api:80',
            $httpClient,
            function (callable $task) {
                $task();
            }
        );
    }

    private function storeCache(ProcessingRequest $request, string $body, int $timestamp): void
    {
        $cache = new FileCache($request, $this->location);
        $cache->store($this->buildResponse($request, $body));
        $this->overrideTimestamp($cache, $timestamp);
    }

    private function storeCacheWithoutTimestamp(ProcessingRequest $request, string $body): void
    {
        $cache = new FileCache($request, $this->location);
        $cache->store($this->buildResponse($request, $body));

        $meta = json_decode(file_get_contents($cache->metaFilePath()), true);
        unset($meta['timestamp']);
        file_put_contents($cache->metaFilePath(), json_encode($meta));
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
