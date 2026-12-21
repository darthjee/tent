<?php

namespace Tent\Tests\Support\Middlewares;

use Tent\Middlewares\Middleware;
use Tent\Models\ProcessingRequest;
use Tent\Models\Response;

/**
 * Mirrors the "Complete Example" of docs/creating-middlewares/custom-middleware.md.
 *
 * Keep it in sync with that example, so the documented code stays covered by tests.
 */
class AddCorrelationIdMiddleware extends Middleware
{
    private string $headerName;

    public function __construct(string $headerName = 'X-Correlation-Id')
    {
        $this->headerName = $headerName;
    }

    public static function build(array $attributes): self
    {
        return new self($attributes['headerName'] ?? 'X-Correlation-Id');
    }

    public function processRequest(ProcessingRequest $request): ProcessingRequest
    {
        $request->setHeader($this->headerName, uniqid('req-', true));
        return $request;
    }

    public function processResponse(Response $response): Response
    {
        $response->setHeader($this->headerName, 'processed');
        return $response;
    }
}
