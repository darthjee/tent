# ProxyRequestHandler (`proxy`)

`ProxyRequestHandler` is a lower-level proxy handler.

It only forwards the request as-is (plus any middlewares you explicitly configure). It does **not** add default header/caching middlewares automatically.

Use this handler when you want custom behavior that differs from `default_proxy`.

## Options

| Option | Type | Required | Default | Description |
|---|---|---|---|---|
| `host` | `string` | Yes (practical) | `''` | Backend host used for proxying |
| `connect_timeout` | `int` (seconds) | No | `5` | Maximum time to establish the connection to the backend (`CURLOPT_CONNECTTIMEOUT`). Must be a non-negative integer (otherwise `\InvalidArgumentException`); `0` disables the timeout |
| `timeout` | `int` (seconds) | No | `30` | Maximum total time for the whole upstream request (`CURLOPT_TIMEOUT`). Must be a non-negative integer (otherwise `\InvalidArgumentException`); `0` disables the timeout |

## Example: Fully custom proxy stack

```php
Configuration::buildRule([
    'handler' => [
        'type' => 'proxy',
        'host' => 'http://api:80'
    ],
    'matchers' => [
        ['method' => 'GET', 'uri' => '/persons', 'type' => 'exact']
    ],
    'middlewares' => [
        [
            'class' => 'Tent\\Middlewares\\RenameHeaderMiddleware',
            'from' => 'Host',
            'to' => 'X-Forwarded-Host'
        ],
        [
            'class' => 'Tent\\Middlewares\\SetHeadersMiddleware',
            'headers' => ['Host' => 'api.internal']
        ],
        [
            'class' => 'Tent\\Middlewares\\FileCacheMiddleware',
            'location' => './cache',
            'matchers' => [
                [
                    'class' => 'Tent\\Matchers\\StatusCodeMatcher',
                    'httpCodes' => ['2xx']
                ]
            ]
        ]
    ]
]);
```

## Example: Proxy to frontend dev server (Vite/HMR)

```php
Configuration::buildRule([
    'handler' => [
        'type' => 'proxy',
        'host' => 'http://frontend:8080'
    ],
    'matchers' => [
        ['method' => 'GET', 'uri' => '/', 'type' => 'exact'],
        ['method' => 'GET', 'uri' => '/assets/js/', 'type' => 'begins_with'],
        ['method' => 'GET', 'uri' => '/assets/css/', 'type' => 'begins_with'],
        ['method' => 'GET', 'uri' => '/@vite/', 'type' => 'begins_with'],
        ['method' => 'GET', 'uri' => '/node_modules/', 'type' => 'begins_with'],
        ['method' => 'GET', 'uri' => '/@react-refresh', 'type' => 'exact']
    ]
]);
```

[← Back to Request Handlers](../request-handlers.md)
