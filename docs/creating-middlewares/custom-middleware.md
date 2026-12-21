# How to Create a Custom Middleware

## 1. Extend the Base Class

Create a class that extends `Tent\Middlewares\Middleware`:

```php
namespace Tent\Middlewares;

use Tent\Models\ProcessingRequest;
use Tent\Models\Response;

class MyCustomMiddleware extends Middleware
{
    public function processRequest(ProcessingRequest $request): ProcessingRequest
    {
        // Custom request logic
        return $request;
    }

    public function processResponse(Response $response): Response
    {
        // Custom response logic
        return $response;
    }
}
```

## 2. Add a `build()` Factory Method

Middlewares are instantiated from configuration arrays using a static `build()` method. This method receives the raw configuration array and should return a new instance:

```php
public static function build(array $attributes): self
{
    $myOption = $attributes['myOption'] ?? 'default';
    return new self($myOption);
}
```

## 3. Implement Request Processing

Use `processRequest()` to modify the incoming request. The `ProcessingRequest` object provides methods such as:

- `$request->setHeader(string $name, string $value)` — Set or override a request header
- `$request->setRequestPath(string $path)` — Change the request path
- `$request->setResponse(Response $response)` — Short-circuit the chain with a pre-built response

### Example: Prepend a path prefix

```php
public function processRequest(ProcessingRequest $request): ProcessingRequest
{
    $path = $request->requestPath();
    $request->setRequestPath('/api' . $path);
    return $request;
}
```

## 4. Short-Circuit the Request Chain

If your middleware can fully handle the request (e.g., returning a cached response), call `$request->setResponse()` to bypass the handler:

```php
public function processRequest(ProcessingRequest $request): ProcessingRequest
{
    $cachedResponse = $this->loadFromCache($request);

    if ($cachedResponse !== null) {
        $request->setResponse($cachedResponse);
    }

    return $request;
}
```

## 5. Implement Response Processing

Use `processResponse()` to inspect or modify the response after the handler runs. The `Response` object provides methods such as:

- `$response->setHeader(string $name, string $value)` — Set or replace a response header. Every existing line with that name (case-insensitive) is replaced, so repeated headers such as `Set-Cookie` collapse to one line. Line breaks are stripped from the name and the value, and an empty name throws `InvalidArgumentException`
- `$response->headers()` / `$response->setHeaders(array $headers)` — Read or replace the raw header lines (`'Name: value'`). To append another line of a repeated header: `$response->setHeaders([...$response->headers(), 'Set-Cookie: a=1']);`
- `$response->setBody(string $body)` / `$response->setHttpCode(int $code)` — Replace the body or the status code

### Example: Add a response header

```php
public function processResponse(Response $response): Response
{
    $response->setHeader('X-Powered-By', 'Tent');
    return $response;
}
```

## Complete Example

```php
namespace Tent\Middlewares;

use Tent\Models\ProcessingRequest;
use Tent\Models\Response;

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
```

[← Back to Creating Middlewares](../creating-middlewares.md)
