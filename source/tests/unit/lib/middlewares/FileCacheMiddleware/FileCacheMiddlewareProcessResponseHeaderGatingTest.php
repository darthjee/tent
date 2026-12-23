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

class FileCacheMiddlewareProcessResponseHeaderGatingTest extends TestCase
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

    public function testProcessResponseWithSkipCacheHeaderConfiguredAndMissingKeepsCurrentBehavior()
    {
        $response = $this->buildResponse(200);

        $middleware = FileCacheMiddleware::build([
            'location' => $this->cacheDir,
            'skip_cache_header' => 'X-Skip-Cache',
            'matchers' => [
                [
                    'class' => \Tent\Matchers\StatusCodeMatcher::class,
                    'httpCodes' => [200],
                ]
            ],
        ]);
        $middleware->processResponse($response);

        $this->cache = new FileCache($this->request, $this->location);
        $this->assertTrue($this->cache->exists());
    }

    public function testProcessResponseSkipsCacheWriteWhenSkipCacheHeaderIsPresent()
    {
        $response = $this->buildResponse(200, [], ['X-Skip-Cache: 1']);

        $middleware = FileCacheMiddleware::build([
            'location' => $this->cacheDir,
            'skip_cache_header' => 'X-Skip-Cache',
            'matchers' => [
                [
                    'class' => \Tent\Matchers\StatusCodeMatcher::class,
                    'httpCodes' => [200],
                ]
            ],
        ]);
        $middleware->processResponse($response);

        $this->cache = new FileCache($this->request, $this->location);
        $this->assertFalse($this->cache->exists());
    }

    public function testProcessResponseSkipsCacheWriteCaseInsensitively()
    {
        $response = $this->buildResponse(200, [], ['x-skip-cache: 1']);

        $middleware = FileCacheMiddleware::build([
            'location' => $this->cacheDir,
            'skip_cache_header' => 'X-SKIP-CACHE',
            'matchers' => [
                [
                    'class' => \Tent\Matchers\StatusCodeMatcher::class,
                    'httpCodes' => [200],
                ]
            ],
        ]);
        $middleware->processResponse($response);

        $this->cache = new FileCache($this->request, $this->location);
        $this->assertFalse($this->cache->exists());
    }

    public function testProcessResponseSkipsCacheWriteWhenSkipCacheHeaderIsOnlyInRequest()
    {
        $response = $this->buildResponse(200, ['X-Skip-Cache' => '1']);

        $middleware = FileCacheMiddleware::build([
            'location' => $this->cacheDir,
            'skip_cache_header' => 'X-Skip-Cache',
            'matchers' => [
                [
                    'class' => \Tent\Matchers\StatusCodeMatcher::class,
                    'httpCodes' => [200],
                ]
            ],
        ]);
        $middleware->processResponse($response);

        $this->cache = new FileCache($this->request, $this->location);
        $this->assertFalse($this->cache->exists());
    }

    public function testProcessResponseWithRequireCacheHeaderNotConfiguredKeepsCurrentBehavior()
    {
        $response = $this->buildResponse(200);

        $middleware = $this->buildMiddleware();
        $middleware->processResponse($response);

        $this->cache = new FileCache($this->request, $this->location);
        $this->assertTrue($this->cache->exists());
    }

    public function testProcessResponseStoresCacheWhenRequireCacheHeaderIsPresentInResponse()
    {
        $response = $this->buildResponse(200, [], ['X-Cache-Allow: 1']);

        $middleware = FileCacheMiddleware::build([
            'location' => $this->cacheDir,
            'require_cache_header' => 'X-Cache-Allow',
            'matchers' => [
                [
                    'class' => \Tent\Matchers\StatusCodeMatcher::class,
                    'httpCodes' => [200],
                ]
            ],
        ]);
        $middleware->processResponse($response);

        $this->cache = new FileCache($this->request, $this->location);
        $this->assertTrue($this->cache->exists());
    }

    public function testProcessResponseSkipsCacheWriteWhenRequireCacheHeaderIsMissingFromResponse()
    {
        $response = $this->buildResponse(200);

        $middleware = FileCacheMiddleware::build([
            'location' => $this->cacheDir,
            'require_cache_header' => 'X-Cache-Allow',
            'matchers' => [
                [
                    'class' => \Tent\Matchers\StatusCodeMatcher::class,
                    'httpCodes' => [200],
                ]
            ],
        ]);
        $middleware->processResponse($response);

        $this->cache = new FileCache($this->request, $this->location);
        $this->assertFalse($this->cache->exists());
    }

    public function testProcessResponseStoresCacheWhenRequireCacheHeaderMatchesCaseInsensitively()
    {
        $response = $this->buildResponse(200, [], ['x-cache-allow: 1']);

        $middleware = FileCacheMiddleware::build([
            'location' => $this->cacheDir,
            'require_cache_header' => 'X-CACHE-ALLOW',
            'matchers' => [
                [
                    'class' => \Tent\Matchers\StatusCodeMatcher::class,
                    'httpCodes' => [200],
                ]
            ],
        ]);
        $middleware->processResponse($response);

        $this->cache = new FileCache($this->request, $this->location);
        $this->assertTrue($this->cache->exists());
    }

    public function testProcessResponseSkipsCacheWriteWhenRequireCacheHeaderIsOnlyInRequest()
    {
        $response = $this->buildResponse(200, ['X-Cache-Allow' => '1']);

        $middleware = FileCacheMiddleware::build([
            'location' => $this->cacheDir,
            'require_cache_header' => 'X-Cache-Allow',
            'matchers' => [
                [
                    'class' => \Tent\Matchers\StatusCodeMatcher::class,
                    'httpCodes' => [200],
                ]
            ],
        ]);
        $middleware->processResponse($response);

        $this->cache = new FileCache($this->request, $this->location);
        $this->assertFalse($this->cache->exists());
    }

    public function testProcessResponseSkipsCacheWriteWhenBothHeadersConfiguredAndBothPresentInResponse()
    {
        $response = $this->buildResponse(200, [], ['X-Skip-Cache: 1', 'X-Cache-Allow: 1']);

        $middleware = FileCacheMiddleware::build([
            'location' => $this->cacheDir,
            'skip_cache_header' => 'X-Skip-Cache',
            'require_cache_header' => 'X-Cache-Allow',
            'matchers' => [
                [
                    'class' => \Tent\Matchers\StatusCodeMatcher::class,
                    'httpCodes' => [200],
                ]
            ],
        ]);
        $middleware->processResponse($response);

        $this->cache = new FileCache($this->request, $this->location);
        $this->assertFalse($this->cache->exists());
    }

    public function testProcessResponseStoresCacheWhenBothConfiguredAndOnlyRequireCacheHeaderPresent()
    {
        $response = $this->buildResponse(200, [], ['X-Cache-Allow: 1']);

        $middleware = FileCacheMiddleware::build([
            'location' => $this->cacheDir,
            'skip_cache_header' => 'X-Skip-Cache',
            'require_cache_header' => 'X-Cache-Allow',
            'matchers' => [
                [
                    'class' => \Tent\Matchers\StatusCodeMatcher::class,
                    'httpCodes' => [200],
                ]
            ],
        ]);
        $middleware->processResponse($response);

        $this->cache = new FileCache($this->request, $this->location);
        $this->assertTrue($this->cache->exists());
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
