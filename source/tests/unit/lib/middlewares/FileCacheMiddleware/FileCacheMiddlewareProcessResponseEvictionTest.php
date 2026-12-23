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
use Tent\Tests\Support\Utils\FileSystemUtils;

class FileCacheMiddlewareProcessResponseEvictionTest extends TestCase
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

    public function testProcessResponseDoesNotStoreEvictedCode()
    {
        $response = $this->buildResponse(404);

        $this->buildEvictingMiddleware(['4xx'])->processResponse($response);

        $this->assertFalse((new FileCache($this->request, $this->location))->exists());
    }

    public function testProcessResponseRemovesExistingEntryWhenCodeEvicted()
    {
        $this->buildEvictingMiddleware(['4xx'])->processResponse($this->buildResponse(200));
        $this->assertTrue((new FileCache($this->request, $this->location))->exists());

        $this->buildEvictingMiddleware(['4xx'])->processResponse($this->buildResponse(404));

        $this->assertFalse((new FileCache($this->request, $this->location))->exists());
    }

    public function testProcessResponseStoresNonEvictedCode()
    {
        $response = $this->buildResponse(200);

        $this->buildEvictingMiddleware(['4xx'])->processResponse($response);

        $this->assertTrue((new FileCache($this->request, $this->location))->exists());
    }

    public function testProcessResponseStoresErrorWhenPolicyDisabled()
    {
        $response = $this->buildResponse(404);

        $this->buildEvictingMiddleware([])->processResponse($response);

        $this->assertTrue((new FileCache($this->request, $this->location))->exists());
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

    private function buildEvictingMiddleware(array $evictOn): FileCacheMiddleware
    {
        return FileCacheMiddleware::build([
            'location' => $this->cacheDir,
            'matchers' => [
                [
                    'class' => \Tent\Matchers\StatusCodeMatcher::class,
                    'httpCodes' => ['2xx', '4xx'],
                ]
            ],
            'evictOn' => $evictOn,
        ]);
    }
}
