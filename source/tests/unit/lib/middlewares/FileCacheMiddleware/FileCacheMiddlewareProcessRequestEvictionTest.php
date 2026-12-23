<?php

namespace Tent\Tests\Middlewares\FileCacheMiddleware;

require_once __DIR__ . '/../../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\Middlewares\FileCacheMiddleware;
use Tent\Log\Logger;
use Tent\Log\LoggerInstance;
use Tent\Log\NullLoggerInstance;
use Tent\Models\FolderLocation;
use Tent\Models\Response;
use Tent\Models\ProcessingRequest;
use Tent\Content\FileCache;
use Tent\Tests\Support\Utils\FileSystemUtils;

class FileCacheMiddlewareProcessRequestEvictionTest extends TestCase
{
    private $cacheDir;
    private $location;
    private $request;
    private $response;
    private $path;
    private $headers;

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

    public function testProcessRequestTreatsEvictedStoredCodeAsMiss()
    {
        $this->path = '/file.txt';
        $this->request = $this->buildRequest($this->path, 'GET');
        $this->buildCacheWithCode(404);

        $result = $this->buildMiddleware(['evictOn' => ['4xx']])->processRequest($this->request);

        $this->assertFalse($result->hasResponse());
    }

    public function testProcessRequestRemovesEvictedEntryFiles()
    {
        $this->path = '/file.txt';
        $this->request = $this->buildRequest($this->path, 'GET');
        $this->buildCacheWithCode(404);

        $this->buildMiddleware(['evictOn' => ['4xx']])->processRequest($this->request);

        $this->assertFalse((new FileCache($this->request, $this->location))->exists());
    }

    public function testProcessRequestServesNonMatchingCodeWithEvictOn()
    {
        $this->path = '/file.txt';
        $this->request = $this->buildRequest($this->path, 'GET');
        $this->buildCache();

        $result = $this->buildMiddleware(['evictOn' => ['4xx']])->processRequest($this->request);

        $this->assertEquals('cached body', $result->response()->body());
    }

    public function testProcessRequestServesStoredErrorByDefault()
    {
        $this->path = '/file.txt';
        $this->request = $this->buildRequest($this->path, 'GET');
        $this->buildCacheWithCode(404);

        $result = $this->buildMiddleware()->processRequest($this->request);

        $this->assertEquals(404, $result->response()->httpCode());
    }

    private function buildRequest(string $path, string $method, array $headers = []): ProcessingRequest
    {
        return new ProcessingRequest([
            'headers' => $headers,
            'requestPath' => $path,
            'requestMethod' => $method
        ]);
    }

    private function buildMiddleware(array $attributes = []): FileCacheMiddleware
    {
        $attributes['location'] = $this->cacheDir;
        return FileCacheMiddleware::build($attributes);
    }

    private function buildCache(): void
    {
        $this->headers = ['Content-Type: text/plain', 'Content-Length: 11'];
        $this->response = new Response([
            'body' => 'cached body',
            'httpCode' => 200,
            'headers' => $this->headers,
            'request' => $this->request
        ]);
        $cache = new FileCache($this->request, $this->location);
        $cache->store($this->response);
    }

    private function buildCacheWithCode(int $httpCode): void
    {
        $response = new Response([
            'body' => 'cached body',
            'httpCode' => $httpCode,
            'headers' => ['Content-Type: text/plain'],
            'request' => $this->request
        ]);
        (new FileCache($this->request, $this->location))->store($response);
    }
}
