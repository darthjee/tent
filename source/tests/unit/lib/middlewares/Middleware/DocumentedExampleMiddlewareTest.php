<?php

namespace Tent\Tests\Middlewares\Middleware;

require_once __DIR__ . '/../../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\Models\Response;
use Tent\Tests\Support\Middlewares\AddCorrelationIdMiddleware;

class DocumentedExampleMiddlewareTest extends TestCase
{
    public function testProcessResponseAddsDefaultCorrelationIdHeader()
    {
        $middleware = AddCorrelationIdMiddleware::build([]);

        $response = $middleware->processResponse($this->buildResponse());

        $this->assertSame(
            ['Content-Type: text/plain', 'X-Other: kept', 'X-Correlation-Id: processed'],
            $response->headers()
        );
    }

    public function testProcessResponseAddsConfiguredCorrelationIdHeader()
    {
        $middleware = AddCorrelationIdMiddleware::build(['headerName' => 'X-Custom-Id']);

        $response = $middleware->processResponse($this->buildResponse());

        $this->assertSame(
            ['Content-Type: text/plain', 'X-Other: kept', 'X-Custom-Id: processed'],
            $response->headers()
        );
    }

    private function buildResponse(): Response
    {
        return new Response([
            'body' => 'foo',
            'httpCode' => 200,
            'headers' => ['Content-Type: text/plain', 'X-Other: kept']
        ]);
    }
}
