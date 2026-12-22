# `SetHeadersMiddleware`

Injects or overrides request headers before the request is forwarded to the backend.

```php
[
    'class' => 'Tent\Middlewares\SetHeadersMiddleware',
    'headers' => [
        'Host'            => 'backend.internal',
        'X-Custom-Header' => 'value'
    ]
]
```

Common uses: setting `Host`, injecting auth tokens, adding routing headers.

---

# `RenameHeaderMiddleware`

Copies the value of one request header to a new name and removes the original.

```php
[
    'class' => 'Tent\Middlewares\RenameHeaderMiddleware',
    'from'  => 'Host',
    'to'    => 'X-Forwarded-Host'
]
```

This is typically paired with `SetHeadersMiddleware`: first preserve the original header, then overwrite it with the correct upstream value. `default_proxy` does this pair automatically.

---

# `SetPathMiddleware`

Rewrites the request path before it reaches the handler.

```php
[
    'class' => 'Tent\Middlewares\SetPathMiddleware',
    'path' => '/index.html'
]
```

Primarily used with `StaticFileHandler` to map `/` to `/index.html` for single-page applications.

---

# `RedirectMiddleware`

Rewrites the request path with a regex replacement and returns a `302` response immediately.

```php
[
    'class' => 'Tent\Middlewares\RedirectMiddleware',
    'pattern' => '/^\/old\/(.*)$/',
    'replacement' => '/new/$1'
]
```

If the regex matches, the middleware sets a `Location` header and short-circuits handler execution.

[← Back to Middlewares](../middlewares.md)
