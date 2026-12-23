<?php

namespace Tent\Tests\RequestHandlers\DefaultProxyRequestHandler;

require_once __DIR__ . '/../../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\RequestHandlers\DefaultProxyRequestHandler;
use Tent\RequestHandlers\RequestHandler;
use Tent\Middlewares\FilterQueryParamsMiddleware;
use Tent\Middlewares\SetHeadersMiddleware;
use Tent\Models\ProcessingRequest;
use Tent\Tests\Support\Utils\FileSystemUtils;
use Tent\Http\HttpClientInterface;
use Tent\Log\Logger;
use Tent\Log\LoggerInstance;
use Tent\Log\NullLoggerInstance;

class DefaultProxyRequestHandlerBuildMiddlewareOrderTest extends TestCase
{
    private ?string $cacheDir = null;

    protected function setUp(): void
    {
        $this->cacheDir = sys_get_temp_dir() . '/default_proxy_build_test_' . uniqid();
        mkdir($this->cacheDir);
        Logger::setInstance(new NullLoggerInstance());
    }

    protected function tearDown(): void
    {
        FileSystemUtils::removeDirRecursive($this->cacheDir);
        Logger::setInstance(new LoggerInstance());
    }

    public function testBuildWithoutFilterQueryParamsDoesNotAddMiddleware()
    {
        $handler = DefaultProxyRequestHandler::build([
            'host' => 'http://backend:80',
            'cache' => false,
        ]);

        $middlewares = $this->getMiddlewares($handler);

        foreach ($middlewares as $middleware) {
            $this->assertNotInstanceOf(FilterQueryParamsMiddleware::class, $middleware);
        }
    }

    public function testBuildWithFilterQueryParamsAddsMiddleware()
    {
        $handler = DefaultProxyRequestHandler::build([
            'host' => 'http://backend:80',
            'cache' => false,
            'filter_query_params' => [
                'params' => ['id'],
                'mode' => 'allow',
            ],
        ]);

        $middlewares = $this->getMiddlewares($handler);
        $hasFilterQueryParamsMiddleware = false;

        foreach ($middlewares as $middleware) {
            if ($middleware instanceof FilterQueryParamsMiddleware) {
                $hasFilterQueryParamsMiddleware = true;
            }
        }

        $this->assertTrue($hasFilterQueryParamsMiddleware);
    }

    public function testBuildWithPrependMiddlewaresRunsBeforeHandlerDefaults()
    {
        $capturedHeaders = null;

        $httpClient = $this->createMock(HttpClientInterface::class);
        $httpClient->method('request')
            ->willReturnCallback(function ($method, $url, $headers) use (&$capturedHeaders) {
                $capturedHeaders = $headers;
                return ['body' => 'upstream body', 'httpCode' => 200, 'headers' => []];
            });

        $handler = RequestHandler::build([
            'type' => 'default_proxy',
            'host' => 'http://backend:80',
            'cache' => false,
            'prependMiddlewares' => [
                [
                    'class' => SetHeadersMiddleware::class,
                    'headers' => ['Host' => 'prepended-host'],
                ],
            ],
        ]);
        $this->injectHttpClient($handler, $httpClient);

        $request = $this->buildRequest();
        $handler->handleRequest($request);

        $this->assertSame('backend:80', $capturedHeaders['Host']);
    }

    private function buildRequest(array $overrides = []): ProcessingRequest
    {
        return new ProcessingRequest([
            'requestMethod' => $overrides['requestMethod'] ?? 'GET',
            'body' => $overrides['body'] ?? null,
            'headers' => $overrides['headers'] ?? [],
            'requestPath' => $overrides['requestPath'] ?? '/api/users',
            'query' => $overrides['query'] ?? '',
        ]);
    }

    private function injectHttpClient(DefaultProxyRequestHandler $handler, HttpClientInterface $httpClient): void
    {
        $reflection = new \ReflectionClass($handler);
        $property = $reflection->getParentClass()->getProperty('httpClient');
        $property->setAccessible(true);
        $property->setValue($handler, $httpClient);
    }

    private function getMiddlewares(DefaultProxyRequestHandler $handler): array
    {
        $reflection = new \ReflectionClass($handler);
        $property = $reflection->getParentClass()->getParentClass()->getProperty('middlewares');
        $property->setAccessible(true);
        return $property->getValue($handler);
    }
}
