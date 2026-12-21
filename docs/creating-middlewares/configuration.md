# Middleware Configuration

Middlewares are added to rules in `docker_volumes/configuration/configure.php` (or rule files in `docker_volumes/configuration/rules/`).

Each middleware is defined as an associative array with a `class` key pointing to the fully-qualified class name, plus any additional configuration options:

```php
Configuration::buildRule([
    'handler' => [
        'type' => 'default_proxy',
        'host' => 'http://api:80'
    ],
    'matchers' => [
        ['method' => 'GET', 'uri' => '/api/', 'type' => 'begins_with']
    ],
    'middlewares' => [
        [
            'class' => 'Tent\\Middlewares\\MyCustomMiddleware',
            'myOption' => 'some-value'
        ],
        [
            'class' => 'Tent\\Middlewares\\SetHeadersMiddleware',
            'headers' => [
                'Host' => 'api.internal'
            ]
        ]
    ]
]);
```

Middlewares are executed in the order they appear in the array.

[← Back to Creating Middlewares](../creating-middlewares.md)
