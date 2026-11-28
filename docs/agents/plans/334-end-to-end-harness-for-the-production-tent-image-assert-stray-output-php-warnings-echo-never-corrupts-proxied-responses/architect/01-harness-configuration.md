# Harness configuration and smoke middleware

Create the Tent configuration mounted into every harness Tent service, and the middleware that deliberately emits stray output.

**`harness/configuration/SmokeOutputMiddleware.php`**

- `namespace Harness;`, `class SmokeOutputMiddleware extends \Tent\Middlewares\Middleware`, with `use Tent\Models\ProcessingRequest;`.
- It **must** define `public static function build(array $attributes): self { return new self(); }`. `Middleware::build()` dispatches to `$attributes['class']::build($attributes)`, so without the override the call resolves back to the base `build()` and recurses forever.
- `processRequest(ProcessingRequest $request): ProcessingRequest` reads `getenv('TENT_HARNESS_EMIT')` and splits it on `,`, trimming each item. Items are handled in order:
  - `warning` → `trigger_error('tent smoke warning', E_USER_WARNING);`
  - `echo` → `echo "tent smoke echo\n";` (16 bytes; the `log`-mode assertion depends on that exact length).
  - Unset, empty or unknown items emit nothing.
- It returns `$request` unchanged.
- Docblock: say plainly that this middleware **deliberately breaks** the "every byte goes through the `Response`" contract of `docs/creating-middlewares.md#output`, for the end-to-end harness only, and that it must never be placed in an image build context.

**`harness/configuration/configure.php`**

- `require_once __DIR__ . '/SmokeOutputMiddleware.php';` must come first. There is no runtime autoload for it.
- Add a single `Configuration::buildRule([...])` with `handler` `default_proxy`, `host` `http://httpbin:80`, `cache` `false`; matcher `GET` / `/` / `begins_with`; `prependMiddlewares` `[['class' => 'Harness\SmokeOutputMiddleware']]` (as in the issue's *Configuration and middleware*). Check how existing configuration files refer to `Configuration` (a `use` statement or the global alias) and do the same.

Both files must be world-readable, because the production image runs as `USER app` (uid 1000): mode `0644`, directory `0755`. Keep them free of a BOM and of anything outside `<?php`. The harness must only see the stray output it emits on purpose.

## Files to Change

- `harness/configuration/configure.php`: new; the single harness rule.
- `harness/configuration/SmokeOutputMiddleware.php`: new; emits the warning and/or echo selected by `TENT_HARNESS_EMIT`.
