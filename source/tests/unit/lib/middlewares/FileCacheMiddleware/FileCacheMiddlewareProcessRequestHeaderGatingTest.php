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

class FileCacheMiddlewareProcessRequestHeaderGatingTest extends TestCase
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

    public function testProcessRequestWithSkipCacheHeaderConfiguredAndMissingKeepsCurrentBehavior()
    {
        $this->path = '/file.txt';
        $this->request = $this->buildRequest($this->path, 'GET');
        $this->buildCache();

        $middleware = $this->buildMiddleware([
            'skip_cache_header' => 'X-Skip-Cache'
        ]);
        $result = $middleware->processRequest($this->request);

        $this->assertTrue($result->hasResponse());
    }

    public function testProcessRequestSkipsCacheReadWhenSkipCacheHeaderIsPresent()
    {
        $this->path = '/file.txt';
        $this->request = $this->buildRequest($this->path, 'GET', [
            'X-Skip-Cache' => '1'
        ]);
        $this->buildCache();

        $middleware = $this->buildMiddleware([
            'skip_cache_header' => 'X-Skip-Cache'
        ]);
        $result = $middleware->processRequest($this->request);

        $this->assertFalse($result->hasResponse());
        $this->assertSame($this->request, $result);
    }

    public function testProcessRequestSkipsCacheReadCaseInsensitively()
    {
        $this->path = '/file.txt';
        $this->request = $this->buildRequest($this->path, 'GET', [
            'x-skip-cache' => '1'
        ]);
        $this->buildCache();

        $middleware = $this->buildMiddleware([
            'skip_cache_header' => 'X-SKIP-CACHE'
        ]);
        $result = $middleware->processRequest($this->request);

        $this->assertFalse($result->hasResponse());
    }

    public function testProcessRequestWithRequireCacheHeaderConfiguredHasNoEffectOnCacheRead()
    {
        $this->path = '/file.txt';
        $this->request = $this->buildRequest($this->path, 'GET');
        $this->buildCache();

        $middleware = $this->buildMiddleware([
            'require_cache_header' => 'X-Cache-Allow'
        ]);
        $result = $middleware->processRequest($this->request);

        $this->assertTrue($result->hasResponse());
        $this->assertEquals('cached body', $result->response()->body());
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
}
