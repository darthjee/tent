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
use Tent\Tests\Support\Http\StubHttpClient;

class CacheStalenessMiddlewareProcessResponseEvictionTest extends TestCase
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

    public function testEvictsEntryWhenRefreshMatchesEvictOn()
    {
        $request = $this->buildStaleRequest();
        $middleware = $this->buildEvictingMiddleware($this->clientReturning(404), ['4xx']);
        $middleware->processResponse($request->response());

        $this->assertFalse((new FileCache($request, $this->location))->exists());
    }

    public function testEvictsEntryOnWildcardFamily()
    {
        $request = $this->buildStaleRequest();
        $middleware = $this->buildEvictingMiddleware($this->clientReturning(410), ['4xx']);
        $middleware->processResponse($request->response());

        $this->assertFalse((new FileCache($request, $this->location))->exists());
    }

    public function testKeepsEntryWhenCodeDoesNotMatchEvictOn()
    {
        $request = $this->buildStaleRequest();
        $middleware = $this->buildEvictingMiddleware($this->clientReturning(500), ['4xx']);
        $middleware->processResponse($request->response());

        $this->assertEquals('stale body', (new FileCache($request, $this->location))->content());
    }

    public function testKeepsEntryByDefaultOn4xx()
    {
        $request = $this->buildStaleRequest();
        $middleware = $this->buildMiddleware($this->clientReturning(404), 300);
        $middleware->processResponse($request->response());

        $this->assertEquals('stale body', (new FileCache($request, $this->location))->content());
    }

    public function testDoesNotEvictWhenRefreshThrows()
    {
        $request = $this->buildStaleRequest();
        $response = $request->response();
        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->method('request')->willThrowException(new \RuntimeException('down'));

        $middleware = $this->buildEvictingMiddleware($httpClient, ['4xx', '5xx']);
        $result = $middleware->processResponse($response);

        $this->assertSame($response, $result);
        $this->assertEquals('stale body', (new FileCache($request, $this->location))->content());
    }

    public function testTransportFailureKeepsTheEntryAndRemovesTheSentinel()
    {
        $request = $this->buildStaleRequest();
        $cache = new FileCache($request, $this->location);
        $timestamp = $cache->timestamp();

        $httpClient = new StubHttpClient([
            'body' => '',
            'httpCode' => 503,
            'headers' => [],
            'errno' => CURLE_PARTIAL_FILE,
            'error' => 'transfer closed',
        ]);
        $this->buildEvictingMiddleware($httpClient, ['5xx'])->processResponse($request->response());

        $this->assertSame('stale body', $cache->content());
        $this->assertSame($timestamp, $cache->timestamp());
        $this->assertFileDoesNotExist($cache->metaFilePath() . '.refreshing');
    }

    public function testSentinelIsRemovedAfterEviction()
    {
        $request = $this->buildStaleRequest();
        $middleware = $this->buildEvictingMiddleware($this->clientReturning(404), ['4xx']);
        $middleware->processResponse($request->response());

        $cache = new FileCache($request, $this->location);
        $this->assertFileDoesNotExist($cache->metaFilePath() . '.refreshing');
    }

    public function testEvictionLogsWarningWithCode()
    {
        $request = $this->buildStaleRequest();
        $logger = $this->createMock(LoggerInstance::class);
        $messages = [];
        $logger->method('log')->willReturnCallback(function ($message, $level) use (&$messages) {
            $messages[] = $message;
        });
        Logger::setInstance($logger);

        $middleware = $this->buildEvictingMiddleware($this->clientReturning(404), ['4xx']);
        $middleware->processResponse($request->response());

        $evictions = array_filter($messages, fn($m) => str_contains($m, '[404]') && str_contains($m, 'evict'));
        $this->assertNotEmpty($evictions);
    }

    private function buildStaleRequest(): ProcessingRequest
    {
        $request = $this->buildRequest('/users', 'GET');
        $this->storeCache($request, 'stale body', time() - 1000);
        $this->serveFromCache($request, 'stale body');
        return $request;
    }

    private function clientReturning(int $httpCode, string $body = 'error body'): HttpClientInterface
    {
        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->method('request')
            ->willReturn(['body' => $body, 'httpCode' => $httpCode, 'headers' => []]);
        return $httpClient;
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
