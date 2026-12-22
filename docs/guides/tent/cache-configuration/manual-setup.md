# Manual `FileCacheMiddleware` setup

When using `proxy` instead of `default_proxy`, configure `FileCacheMiddleware` explicitly. A cache hit skips every request middleware listed after it, and a [`CacheStalenessMiddleware`](../middlewares/cache-staleness.md#cachestalenessmiddleware) refresh does not include their changes either, so list the ones the upstream needs, such as the `Host` header ones, **before** it:

```php
Configuration::buildRule([
    'handler' => [
        'type' => 'proxy',
        'host' => 'http://api:3000'
    ],
    'matchers' => [
        ['method' => 'GET', 'uri' => '/api/', 'type' => 'begins_with']
    ],
    'middlewares' => [
        // Fix the Host header for the backend
        [
            'class' => 'Tent\Middlewares\RenameHeaderMiddleware',
            'from'  => 'Host',
            'to'    => 'X-Forwarded-Host'
        ],
        [
            'class'   => 'Tent\Middlewares\SetHeadersMiddleware',
            'headers' => ['Host' => 'api']
        ],
        // Then cache — short-circuits on hit, skipping the backend entirely
        [
            'class'                 => 'Tent\Middlewares\FileCacheMiddleware',
            'location'              => './cache',
            'require_cache_header'  => 'X-Cache-Allow',
            'matchers' => [
                [
                    'class'     => 'Tent\Matchers\StatusCodeMatcher',
                    'httpCodes' => ['2xx']
                ],
                [
                    'class'          => 'Tent\Matchers\RequestMethodMatcher',
                    'requestMethods' => ['GET']
                ]
            ]
        ]
    ]
]);
```

[← Back to Cache Configuration](../cache-configuration.md)
