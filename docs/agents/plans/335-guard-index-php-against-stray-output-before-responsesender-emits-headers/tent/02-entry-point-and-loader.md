# Entry point and loader

Rewrite `source/source/index.php` so the guard runs before anything else can print:

```php
<?php

use Tent\Models\Request;
use Tent\Models\Response;
use Tent\Service\OutputGuard;
use Tent\Service\RequestProcessor;
use Tent\Service\ResponseSender;

require_once __DIR__ . '/lib/service/OutputGuard.php';

$guard = OutputGuard::fromEnvironment();
$guard->start();

require_once __DIR__ . '/loader.php';

/**
 * Sends the HTTP response to the client.
 *
 * @param Response $response The response to send.
 * @return void
 */
function send_response(Response $response)
{
    (new ResponseSender())->send($response);
}

try {
    $configFile = __DIR__ . '/configuration/configure.php';
    if (file_exists($configFile)) {
        require_once $configFile;
    }

    $request  = new Request();
    $response = RequestProcessor::handleRequest($request);

    $guard->discard();
    send_response($response);
} finally {
    $guard->discard();
}
```

- There is no bare `ob_start()`. `send_response()` keeps its signature.
- `discard()` is the penultimate statement of the `try`, and the `finally` call does nothing once it has run.
- Add `require_once __DIR__ . '/lib/service/OutputGuard.php';` to `source/source/loader.php` in the `lib/service/` group, next to `RequestProcessor.php`. It does nothing at runtime (already loaded) but keeps the loader the complete class list.
- Sanity check after the change: the dev app (`tent_app`) still serves a proxied route and a static file normally.

## Files to Change

- `source/source/index.php` — early guard, `try`/`finally`, single discard point.
- `source/source/loader.php` — register `lib/service/OutputGuard.php`.
