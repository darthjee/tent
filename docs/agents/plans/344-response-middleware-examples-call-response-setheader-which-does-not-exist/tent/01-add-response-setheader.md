# Add Response::setHeader()

Add the method to `Tent\Models\Response`, next to `setHeaders()`, following the shared contract in [plan.md](../plan.md#shared-contracts). Suggested shape:

```php
public function setHeader(string $name, string $value): string
{
    $name = str_replace(["\r", "\n"], '', $name);
    $value = str_replace(["\r", "\n"], '', $value);

    if (trim($name) === '') {
        throw new \InvalidArgumentException('Header name must not be empty');
    }

    $kept = array_filter($this->headers, function ($line) use ($name) {
        if (strpos($line, ':') === false) {
            return true;
        }
        [$lineName] = explode(':', $line, 2);
        return strcasecmp(trim($lineName), trim($name)) !== 0;
    });

    $kept[] = "$name: $value";
    $this->headers = array_values($kept);

    return $value;
}
```

The docblock should explain the replace-all behavior (including that repeated headers like `Set-Cookie` collapse to one line, and that `setHeaders()` is the way to append another line), the CR/LF stripping, the `@throws \InvalidArgumentException`, and the return value. Keep phpcs/phpmd clean: extract a private helper if the closure trips a complexity rule.

The `AddPoweredByHeaderMiddleware` example in the `Middleware.php` docblock already calls `$response->setHeader('X-Powered-By', 'Tent')`, so it becomes valid as written. Check it and change nothing unless it has drifted.

## Files to Change

- `source/source/lib/models/Response.php`: add `setHeader()` with its docblock.
- `source/source/lib/middlewares/Middleware.php`: check only. The docblock example now works, so no edit is expected.
