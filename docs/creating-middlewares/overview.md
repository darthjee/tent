# Overview

## What Are Middlewares?

Middlewares sit between the incoming HTTP request and the final request handler (proxy, static file, etc.). Each middleware can:

- **Modify the request** before it reaches the handler (e.g., change headers, rewrite paths)
- **Modify the response** before it is sent to the client (e.g., add headers, cache the response)
- **Short-circuit the chain** by providing a response directly, skipping the handler entirely (e.g., serving from cache)

Middlewares are executed in the order they are defined in the configuration, forming a processing chain.


## Middleware Interface

All middlewares extend the abstract `Tent\Middlewares\Middleware` base class and can override two methods:

### `processRequest(ProcessingRequest $request): ProcessingRequest`

Called before the request reaches the handler. Use this to:

- Modify request headers
- Rewrite the request path
- Read from cache and short-circuit the chain

```php
public function processRequest(ProcessingRequest $request): ProcessingRequest
{
    // Modify the request here
    return $request;
}
```

### `processResponse(Response $response): Response`

Called on every response before it is sent, whether it was produced by the handler or set by a request middleware (e.g. a cache hit). Use this to:

- Add or modify response headers
- Cache the response to disk
- Transform the response body

```php
public function processResponse(Response $response): Response
{
    // Modify the response here
    return $response;
}
```

The base class provides default no-op implementations for both methods, so you only need to override the ones relevant to your middleware.

[← Back to Creating Middlewares](../creating-middlewares.md)
