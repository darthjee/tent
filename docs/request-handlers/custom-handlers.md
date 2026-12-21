# Custom Handlers

## Using `class` Instead of `type`

You can define the handler explicitly with a class name:

```php
use Tent\RequestHandlers\DefaultProxyRequestHandler;

Configuration::buildRule([
    'handler' => [
        'class' => DefaultProxyRequestHandler::class,
        'host' => 'http://api:80',
        'cache' => false
    ],
    'matchers' => [
        ['method' => 'GET', 'uri' => '/persons', 'type' => 'exact']
    ]
]);
```

This is useful when you want to be explicit or when using custom handler classes.

## Output

A custom handler must send every byte through the `Response` it returns. Tent sends that response once, after the handler and the middlewares have run.

```php
return new Response([
    'body' => 'Hello',
    'httpCode' => 200,
    'headers' => ['Content-Type: text/plain']
]);
```

- Anything printed directly (`echo`, `var_dump()`, or a byte order mark or blank line before `<?php` in a configuration or extension file) is discarded, unless `TENT_OUTPUT_GUARD=off`.
- PHP warnings, notices and deprecations are not printed: unless `TENT_OUTPUT_GUARD=off`, Tent turns `display_errors` off, so they go to the error log.
- To find the culprit of stray output, set `TENT_OUTPUT_GUARD=log`: it logs how many bytes were dropped and an excerpt, which may contain sensitive data.
- Calling `header()` directly, or writing or streaming straight to the output (`readfile()`, `php://output`, `flush()`), is unsupported.
- Do not end the request with `exit` or `die`, and catch the exceptions you want to answer yourself. Unless `TENT_OUTPUT_GUARD=off`, an escaping exception, fatal error or `exit` makes Tent answer `500 Internal Server Error` with `Cache-Control: no-store`, without the error message, provided the headers were not sent yet.

See [Stray output](../guides/tent/reference/stray-output.md#stray-output) and [Failed requests](../guides/tent/reference/stray-output.md#failed-requests) in the reference.

[← Back to Request Handlers](../request-handlers.md)
