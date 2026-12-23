<?php

namespace Tent\Tests\Middlewares\FileCacheMiddleware;

require_once __DIR__ . '/../../../../support/loader.php';


use PHPUnit\Framework\TestCase;
use Tent\Middlewares\FileCacheMiddleware;
use Tent\Models\FolderLocation;
use Tent\Models\Response;
use Tent\Models\ProcessingRequest;
use Tent\Content\FileCache;
use Tent\Log\Logger;
use Tent\Log\LoggerInstance;
use Tent\Log\NullLoggerInstance;
use Tent\Utils\CacheFilePath;
use Tent\Tests\Support\Utils\FileSystemUtils;

class FileCacheMiddlewareProcessResponseStorageTest extends TestCase
{
    private $cacheDir;
    private $location;
    private $headers;
    private $cache;
    private $request;
    private $path;

    protected function setUp(): void
    {
        $this->cacheDir = sys_get_temp_dir() . '/filecache_middleware_test_' . uniqid();
        mkdir($this->cacheDir);
        $this->location = new FolderLocation($this->cacheDir);
        Logger::setInstance(new NullLoggerInstance());
    }

    protected function tearDown(): void
    {
        FileSystemUtils::removeDirRecursive($this->cacheDir);
        Logger::setInstance(new LoggerInstance());
    }

    public function testProcessResponseStoresCache()
    {
        $response = $this->buildResponse(200);

        $middleware = $this->buildMiddleware();
        $middleware->processResponse($response);

        $this->cache = new FileCache($this->request, $this->location);
        $this->assertTrue($this->cache->exists());
        $this->assertEquals('cached body', $this->cache->content());
        foreach ($this->headers as $header) {
            $this->assertContains($header, $this->cache->headers());
        }
    }

    public function testProcessResponseWrongCode()
    {
        $response = $this->buildResponse(403);

        $middleware = $this->buildMiddleware();
        $middleware->processResponse($response);

        $this->cache = new FileCache($this->request, $this->location);
        $this->assertFalse($this->cache->exists());
    }

    public function testProcessResponseWithConfiguredHttpCode()
    {
        $response = $this->buildResponse(403);

        $middleware = $this->buildMiddleware([403]);
        $middleware->processResponse($response);

        $this->cache = new FileCache($this->request, $this->location);
        $this->assertTrue($this->cache->exists());
    }

    public function testProcessResponseWithWildCardCodes()
    {
        $response = $this->buildResponse(403);

        $middleware = $this->buildMiddleware(['4XX']);
        $middleware->processResponse($response);

        $this->cache = new FileCache($this->request, $this->location);
        $this->assertTrue($this->cache->exists());
    }

    public function testProcessResponseDoesNotOverwriteExistingCache()
    {
        $response = $this->buildResponse(200);

        $hash = hash('sha256', '');
        $bodyFile = CacheFilePath::path('body', $this->cacheDir . '/file.txt', $hash);
        $metaFile = CacheFilePath::path('meta', $this->cacheDir . '/file.txt', $hash);
        mkdir(dirname($bodyFile), 0777, true);
        file_put_contents($bodyFile, 'original body');
        file_put_contents($metaFile, json_encode(['headers' => ["Header1: original", "Header2: value"]]));

        $middleware = $this->buildMiddleware();
        $middleware->processResponse($response);

        $this->assertEquals('original body', file_get_contents($bodyFile));
        $meta = json_decode(file_get_contents($metaFile), true);
        $this->assertEquals(["Header1: original", "Header2: value"], $meta['headers']);
    }

    private function buildResponse(int $httpCode, array $requestHeaders = [], array $responseHeaders = [])
    {
        $this->path = '/file.txt';
        $this->headers = array_merge(['Content-Type: text/plain', 'Content-Length: 11'], $responseHeaders);
        $this->request = $this->buildRequest($this->path, 'GET', $requestHeaders);

        return new Response([
            'body' => 'cached body', 'httpCode' => $httpCode, 'headers' => $this->headers,
            'request' => $this->request
        ]);
    }

    private function buildRequest(string $path, string $method, array $headers = []): ProcessingRequest
    {
        return new ProcessingRequest([
            'headers' => $headers,
            'requestPath' => $path,
            'requestMethod' => $method
        ]);
    }

    private function buildMiddleware(array $httpCodes = [200]): FileCacheMiddleware
    {
        return FileCacheMiddleware::build([
            'location' => $this->cacheDir,
            'matchers' => [
                [
                    'class' => \Tent\Matchers\StatusCodeMatcher::class,
                    'httpCodes' => $httpCodes,
                ]
            ],
        ]);
    }
}
