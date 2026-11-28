# Issue: Guard index.php against stray output before ResponseSender emits headers

## Description

Origin: #335, spawned from #329 ("Spawned from #329"). #329 shipped the production PHP settings at the image level and explicitly put the code-level guard out of scope, tracking it as #335. A comment on #335 records the gap that motivates this issue: `tent-<tag>-source.tar.gz`, built by `scripts/upload_release_package.sh` from `source/source`, serves deployments without Docker, and the image's ini cannot reach them.

Affected package: `source/source` (unlike #329, which touched only `dockerfiles/` and the docs).

Related issues: #329 (image-level PHP settings), #334 (end-to-end harness for the production image), #336 (`expose_php` / `X-Powered-By`).

Related documentation: `docs/agents/architecture.md` for the entry-point lifecycle and the `Logger` classes, and the consumer guides that document the PHP settings required by source-tarball deployments.

### Current behaviour (reference)

| Location | Behaviour today |
| --- | --- |
| [source/source/index.php](https://github.com/darthjee/tent/blob/main/source/source/index.php) | Requires `loader.php`, requires `configuration/configure.php` when present, defines `send_response(Response $response)`, then runs `RequestProcessor::handleRequest($request)` and `send_response($response)`. No output buffering at any point: whatever is printed before `send_response()` reaches the SAPI first. |
| [source/source/lib/service/RequestProcessor.php](https://github.com/darthjee/tent/blob/main/source/source/lib/service/RequestProcessor.php) | `handleRequest()` is a static entry point that wraps the incoming request in a `ProcessingRequest` and delegates to `handle()`; `handle()` resolves the first matching `Rule` (falling back to `MissingRequestHandler`) and returns `$handler->handleRequest($this->request)`. It never writes output and knows nothing about headers. |
| [source/source/lib/service/ResponseSender.php](https://github.com/darthjee/tent/blob/main/source/source/lib/service/ResponseSender.php) | `send()` clamps the status to 100-599 (otherwise 500), calls the status emitter (default `http_response_code()`), emits every header through the header emitter with `replace = false`, then `echo $response->body()`. Header and status emitters are injectable callables, which is why this class is testable at all. Once any output has been sent, both emitters fail silently. |
| [source/source/lib/log/LoggerInstance.php](https://github.com/darthjee/tent/blob/main/source/source/lib/log/LoggerInstance.php) | `log($message, $level)` returns early when disabled or when the level is below the threshold, otherwise writes `error_log('[LEVEL] ' . $message)`. Threshold comes from `LOG_LEVEL` (default `debug`), i.e. diagnostics already go to the SAPI error log and never to the response body. |
| [source/source/lib/log/Logger.php](https://github.com/darthjee/tent/blob/main/source/source/lib/log/Logger.php) | Static facade: `debug()`, `info()`, `warn()`, `error()`, plus `setInstance()`, `enable()` and `disable()` used by tests. |
| [source/source/loader.php](https://github.com/darthjee/tent/blob/main/source/source/loader.php) | Manual `require_once` list grouped by domain (`lib/log/` entries load before `lib/service/`). There is no PSR-4 autoload at runtime, so any new class must be registered here explicitly. |

## Problem

`source/source/index.php` is the single entry point every request reaches after Apache's rewrite. It requires `loader.php`, optionally requires `configuration/configure.php`, then builds the whole response through `RequestProcessor::handleRequest()` and only afterwards calls `send_response()` -> `ResponseSender::send()`.

`ResponseSender::send()` is the only place in the codebase that emits the HTTP status code, the header lines and the body. Everything the pipeline accumulates is held in a `Response` object until that single moment. The entry point, however, gives no protection between the beginning of the script and that moment: any byte printed in between is flushed to the SAPI first, so `http_response_code()` and `header()` become no-ops. The result is silent corruption: upstream headers are dropped, the real status collapses to 200, and the body is prefixed with the stray output.

Triggers are ordinary and not all of them are PHP-level mistakes:

- a PHP warning or notice emitted while a mounted `configuration/configure.php` or a user-supplied middleware is loaded, when `display_errors` is on;
- a deprecation raised by a middleware on a newer PHP minor;
- a UTF-8 BOM or trailing newline after `?>` in a mounted configuration file;
- a stray `echo` or `var_dump()` left in a middleware while debugging.

#329 addressed the most common source at the image level by shipping `display_errors = Off` for the production image. That leaves the code path itself unprotected: a consumer re-enabling `display_errors` through a `conf.d` drop-in, the development images, or any stray output from a mounted file still corrupts the response. The code-level guard is the only protection that reaches source-tarball deployments (`tent-<tag>-source.tar.gz`), whose PHP configuration belongs to the operator and cannot be controlled by the image.

## Expected Behavior

- A warning, notice, deprecation, BOM or stray `echo` fired between the start of `index.php` and `send_response()` never reaches the client.
- Proxied responses are byte-identical to upstream when no stray output occurs: status and header emission is unchanged, since `ResponseSender` is untouched.
- Third-party `Set-Cookie` style repeated headers still reach the client, as `send()` still emits them with `replace = false`.
- The body emitted by `ResponseSender::send()` is never swallowed and never truncated by the guard.
- An uncaught exception thrown by `RequestProcessor::handleRequest()` still leaves the buffer drained and discarded.
- With `TENT_OUTPUT_GUARD=off`, behaviour is identical to the current release.
- The guard works with `display_errors = On` and does not depend on any ini directive or on the Docker image.
- Source-tarball deployments get the same protection with no configuration change.
- On a fatal error no stray output or error text reaches the client: with `display_errors = Off` the client gets a 500 with an empty body (the 200 left with `display_errors = On` is #340).

## Solution

New class `Tent\Service\OutputGuard`, owned by the entry point. Unlike `ResponseSender`, whose `header()` / `http_response_code()` emitters must be injected because they have no visible effect under the CLI, the `ob_*` functions work normally inside PHPUnit, so the guard calls them directly and takes no injected callables.

```php
<?php

namespace Tent\Service;

use Tent\Log\Logger;

/**
 * Guards the response against output printed before ResponseSender emits the
 * status code and the headers.
 */
final class OutputGuard
{
    public const MODE_OFF     = 'off';
    public const MODE_LOG     = 'log';
    public const MODE_DISCARD = 'discard';

    /** @var int Chunk size handed to ob_start(): the callback receives output in pieces of this size. */
    private const CHUNK_SIZE = 4096;

    private string $mode;
    private bool $started = false;
    private bool $closed = false;
    private int $baseLevel = 0;
    private int $discardedBytes = 0;
    private string $excerpt = '';

    public function __construct(string $mode = self::MODE_DISCARD);

    /** Reads TENT_OUTPUT_GUARD, falling back to discard on any unknown value. */
    public static function fromEnvironment(): self;

    /**
     * Records ob_get_level() as the base level, then opens the guard's own buffer
     * with ob_start([$this, 'capture'], self::CHUNK_SIZE). No-op in mode off.
     */
    public function start(): void;

    /**
     * Output callback: counts the bytes, keeps the first bytes as the log excerpt,
     * and always returns '' so nothing reaches the SAPI.
     */
    public function capture(string $chunk, int $phase): string;

    /** Unwinds every buffer down to the base level and drops the content. */
    public function discard(): void;
}
```

`OutputGuard.php` has no load-time dependencies: `use Tent\Log\Logger` is resolved lazily, and `Logger` is only called from `discard()`, which runs after `loader.php` has been required.

The entry point becomes:

```php
<?php

use Tent\Models\Request;
use Tent\Models\Response;
use Tent\Service\OutputGuard;
use Tent\Service\RequestProcessor;
use Tent\Service\ResponseSender;

require_once __DIR__ . '/lib/service/OutputGuard.php';   // loaded first: nothing may reach the SAPI before the headers

$guard = OutputGuard::fromEnvironment();
$guard->start();                                          // records the base level, opens the guard's buffer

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

    $guard->discard();                         // single discard point, last moment before the headers
    send_response($response);
} finally {
    $guard->discard();                         // idempotent, covers the exception path
}
```

#### Semantics

1. `OutputGuard.php` is required and the guard started before `loader.php`, because the loader, the mounted `configuration/configure.php` and anything it requires are stray-output sources; a buffer opened after those requires would miss exactly the case the issue describes. Since the guard is created first, its mode is known before any buffer is opened.
2. `OutputGuard::start()` records `ob_get_level()` as the base level **before** opening its own buffer with `ob_start([$this, 'capture'], CHUNK_SIZE)`, and marks itself started. Buffers already open below the base level (`output_buffering` from `php.ini-production`, `zlib.output_compression`, PHPUnit's own buffer in tests) are never touched. When the mode is `off`, `start()` opens nothing: behaviour is byte-for-byte the current release.
3. `capture()` is the buffer's output callback. PHP hands it the content in chunks of `CHUNK_SIZE`; it adds the length to the discarded byte count, keeps the first bytes as the log excerpt, and always returns `''`. Memory use is therefore bounded by the chunk size whatever the amount of stray output; no accumulation cap is needed.
4. `discard()` unwinds every buffer above the base level, including buffers opened by user code inside a middleware, so their content passes through `capture()` and is dropped instead of being left to the SAPI. It then writes the log line (mode `log`, non-empty content only) and marks the guard closed.
5. `discard()` is called exactly twice: immediately before `send_response()` and in the `finally` block. The second call is a no-op once the first has run, so the guard is idempotent.
6. The guard never builds or mutates a `Response`, never touches status or headers, and never replaces `ResponseSender`.
7. Output produced by `ResponseSender::send()` itself (the `echo $response->body()`) happens after the guard's buffer is closed and therefore reaches the client unchanged (through any buffer below the base level, as today).
8. On a fatal error `finally` does not run, but PHP still invokes `capture()` with the final flag at shutdown, so stray output and the fatal message are discarded too, and the headers have not been sent yet. With `display_errors = Off` (production image) PHP itself sets the status to 500, so the client receives a **500 with an empty body even when stray output preceded the fatal error** (today that case yields a corrupted 200). With `display_errors = On` PHP does not set the 500, so the client receives a 200 with an empty body; fixing the status in that case is #340.

#### Configuration

`TENT_OUTPUT_GUARD` selects the mode, read once per request through `getenv()`, the same way `LoggerInstance` reads `LOG_LEVEL`. No `$_SERVER` / `$_ENV` fallback is added: under mod_php `getenv()` consults Apache's per-request environment (`SetEnv` / `PassEnv`) first and then the process environment, and under PHP-FPM it sees the FastCGI parameters, so it already covers every supported way of passing the value.

How the value reaches PHP:

- **Docker image**: `-e TENT_OUTPUT_GUARD=…` lands in the environment inherited by `apache2-foreground`, exactly like `LOG_LEVEL`. Nothing to add.
- **Source tarball**: an Apache started by systemd does not inherit a shell's environment. Supported options: `SetEnv TENT_OUTPUT_GUARD log` in the vhost or in the shipped `.htaccess` (requires `AllowOverride FileInfo`); `export TENT_OUTPUT_GUARD=log` in `/etc/apache2/envvars`; under PHP-FPM (`clear_env = yes` by default), `env[TENT_OUTPUT_GUARD] = log` in the pool, or `SetEnv` with `proxy_fcgi`.
- **Failure mode is benign**: a value that never arrives means `discard`, the safe default. Only opting into `off` or `log` depends on propagation.
- The shipped `.htaccess` gets no default `SetEnv` line: the default lives in the code.

Modes:

| Value | Behaviour |
| --- | --- |
| `off` | No buffer is started. Current behaviour byte for byte: warnings reach the response, headers may be lost. Used by the development images and by anyone who wants the diagnostic visible. |
| `log` | The content is discarded; a `warn` line with the byte count and a `debug` line with the escaped excerpt are written through `Logger` (see Performance & security). |
| `discard` | The content is discarded silently. Default when the variable is unset, empty or unknown. |

The default never depends on `LOG_LEVEL`: response integrity is not a logging concern, and a consumer lowering the log level must not silently re-enable the corruption path. A deployment that wants the diagnostic in the error log sets `log`; a deployment that also raises `LOG_LEVEL` keeps the detail.

#### Detection

The guard is a safety net, not a diagnostic tool. What it reports is limited to what it observes: the number of bytes discarded and a truncated, escaped excerpt of the content. With a single discard point it cannot tell whether the output happened before or after the pipeline produced the response, nor attribute it to a specific middleware, and it does not attempt to.

### Design decisions

| Decision | Choice | Rationale |
| --- | --- | --- |
| Where the guard lives | Dedicated class `Tent\Service\OutputGuard`, instantiated at the top of `index.php` | Keeps the entry point readable, and gives the test suite a unit to target; the buffer is exercised with real `ob_*` calls, so no injected callables are needed. |
| Buffer position | `OutputGuard.php` required and `start()` called before `require_once loader.php`; the guard opens its own buffer | The mounted configuration and the middlewares it loads are the likeliest stray-output sources; a later buffer would miss them. Creating the guard first means its mode and the base level are known before any buffer exists, which a bare `ob_start()` ahead of the guard could not offer (it contradicted mode `off` and made the base level ambiguous). |
| Discard point | Single call immediately before `send_response()` | `ResponseSender::send()` is the last moment at which the buffer can still be drained without side effects. |
| Exception safety | `try`/`finally` around configuration, `handleRequest()` and `send_response()`, with an idempotent `discard()`; a failing `loader.php` is a fatal error, covered by the shutdown-time `capture()` call | The buffer must not be left open when the pipeline throws. |
| What happens to the captured output | Always discarded. In mode `log` only: a `warn` line with the byte count (no content), plus a separate `debug` line with the first 200 bytes, control characters escaped and a `…(truncated)` marker | The byte count is safe to log at any level; the excerpt can hold secrets (a `var_dump` of the request or the configuration), so it sits at `debug`, where `LOG_LEVEL=info` or higher removes it. Escaping prevents log injection. Everything lands in the SAPI error log through `LoggerInstance`, never in the response, and every line is bounded. |
| Runtime switch | `TENT_OUTPUT_GUARD=off|log|discard`, default `discard` | Lets the development images keep visible warnings without forking the code path, and gives production a safe default with no configuration. |
| Memory bound | Output callback with `CHUNK_SIZE` that returns `''`, keeping only a byte count and a short excerpt | A bare `ob_start()` keeps the whole buffer in memory until it is read, so a cap enforced at `discard()` could not bound memory. Chunked capture bounds it by construction, so no `MAX_BYTES` cap or overflow state is needed. |
| Streaming and direct writes | Out of scope | Every Tent body originates from a `Response` and is emitted once by `ResponseSender`. A handler writing straight to the output bypasses the response model and stays documented as unsupported. |
| Autoloading | Explicit `require_once` in `source/source/loader.php` | No PSR-4 autoload exists at runtime. |

#### Alternatives considered

| Alternative | Why it was rejected |
| --- | --- |
| Inline closure in `index.php` (`ob_start(fn ($c) => '', 4096)`, no class) | Cannot be unit-tested, leaves no room for mode `log` or the excerpt, and moves the mode/env logic into the untested entry point. |
| `auto_prepend_file` or ini `output_handler` | Ini-level: it does not reach source-tarball deployments unless the operator configures it, which is the gap this issue exists to close (same limitation as #329). |
| `headers_sent()` check in `ResponseSender` (detect and log) | Diagnoses but does not prevent: the response is still corrupted. Worth having as a complement (it also catches direct writes), but out of scope here. |
| Guard as the first request middleware | Middlewares run after `configuration/configure.php` is loaded, so it misses the main stray-output source. |
| Plain `ob_start()` + `ob_end_clean()` without a callback | Unbounded memory, contradicts mode `off`, and makes the base level ambiguous (see Semantics). |
| Fail loudly: answer 500 whenever stray output is detected | Turns a harmless deprecation notice into an outage; trades availability for visibility, against the goal of preserving the upstream response. |

#### Edge cases (pinned)

- `TENT_OUTPUT_GUARD` unset, empty or whitespace -> `discard`.
- Unrecognised value (typo) -> `discard`, nothing visible to the client, and a `warn` Logger line `unknown TENT_OUTPUT_GUARD value '<value>', using discard` in the error log on every request (deliberately noisy for a misconfiguration). `fromEnvironment()` runs before `loader.php`, so `Logger` is not loaded yet: the guard keeps the raw value and writes the line from `discard()`.
- `off` -> no buffer, so `ob_get_level()` and `http_response_code()` behave as in the current release.
- Empty buffer -> no log line at all, so the happy path stays silent whatever the mode.
- Content produced after `discard()` but before `send_response()` -> not possible within the entry point; `discard()` is the penultimate statement of the `try` block.
- `handleRequest()` throws -> `finally` drains and discards, the exception propagates untouched, and PHP's normal error output applies. The guard does not synthesise a 500 response.
- Large or runaway stray output -> handed to `capture()` in `CHUNK_SIZE` pieces and dropped as it arrives; only the byte count and the excerpt are kept, so memory stays bounded.
- Buffer opened by user code and left open -> unwound by `discard()` down to the recorded base level; its content counts as stray output.
- User code closes more buffers than it opened (closing the guard's buffer) -> `ob_get_level() <= base` at `discard()`; `discard()` touches no buffer, and in mode `log` writes a `warn` line saying the guard was closed early. Output produced after that point leaks; accepted.
- Buffers below the base level (`output_buffering` from `php.ini-production`, `zlib.output_compression`, PHPUnit's buffer) -> left alone; the body emitted by `ResponseSender` goes through them exactly as today.
- `ResponseSender::send()` throws halfway -> the `finally` `discard()` is a no-op because the guard is already closed; the exception propagates.
- Fatal error (`finally` skipped) -> PHP calls `capture()` with the final flag at shutdown, so the content is discarded. `display_errors = Off`: 500 with an empty body (set by PHP, since no header was sent). `display_errors = On`: 200 with an empty body; status handling is #340.
- `header()` called directly by a middleware -> now takes effect even after stray output, because the output is buffered. Not a supported extension point: headers belong on the `Response`; documented as unsupported.
- Mode `log` with `LOG_LEVEL=error` -> the `warn` line is filtered by `LoggerInstance` and nothing is logged; the content is still discarded. Accepted: log filtering is `LOG_LEVEL`'s job.
- `send_response()` output -> emitted after the buffers are closed, so the body is never swallowed.

### Scope

#### In scope

- New class `Tent\Service\OutputGuard`, the `index.php` changes (early `require_once` of the guard, guard creation and `start()`, `try`/`finally`) and its `require_once` in `source/source/loader.php`.
- The `TENT_OUTPUT_GUARD=off|log|discard` switch, default `discard`.
- Development images set `TENT_OUTPUT_GUARD=off` (`dockerfiles/dev_tent*` / `docker-compose.yml`), so developers keep seeing warnings in the response; without it the new default would silently hide them in dev.
- Unit tests for `OutputGuard` (the only automated gate; `tent-test` / CI images need no change) and a documented manual check of the entry point in the dev stack. The automated end-to-end scenario belongs to #334 (see Testing).
- Documentation: `docs/agents/architecture.md` (entry-point lifecycle) and the consumer guides (`TENT_OUTPUT_GUARD` next to the PHP settings documented by #329).

#### Out of scope

- **Fatal errors** (`E_ERROR`, out-of-memory, `Class not found`, `E_PARSE` in a mounted configuration) skip `finally`, so PHP flushes the buffer at shutdown and the stray output still reaches the client. Documented as a known gap; in the production image `display_errors = Off` (#329) limits it. Handling it (a shutdown function that discards and emits a 500) needs its own decision because it would make the guard touch the status: tracked in #340.
- **A `headers_sent()` check in `ResponseSender`** (logging a warning when headers were already sent, which would also catch direct writes): `ResponseSender` stays untouched in this issue; tracked as #341.
- Streaming and handlers writing straight to the output (unsupported, see Design decisions).
- Any change to `ResponseSender`, `RequestProcessor` or the handler chain.
- The end-to-end harness for the production image (#334) and `expose_php` / `X-Powered-By` (#336).
- Image-level ini settings (done in #329).

### Performance & security

#### Performance

- Tent builds the whole `Response` before `ResponseSender::send()`, so buffering adds no latency and does not change time to first byte.
- Happy path (no stray output): `capture()` runs once, with an empty string, when the buffer is closed. Mode `off` costs nothing.
- Runaway output costs one callback call per `CHUNK_SIZE` (4 KB); memory stays bounded by the chunk size (see Semantics).

#### Security

- **Benefit**: with `display_errors = On`, warnings leak absolute file paths and internals to clients; the guard stops that disclosure.
- **Secrets in the excerpt**: stray output is often a `var_dump` of the request or the configuration and may contain `Authorization` headers, cookies or credentials. The excerpt is therefore logged only in mode `log`, only at `debug` level, and capped at 200 bytes; the `warn` line carries the byte count alone, e.g. `[WARN] OutputGuard discarded 1234 bytes of stray output before the response was sent`.
- **Log injection**: newlines and control characters in the excerpt are escaped (`\n`, `\x00`, …), so the content cannot forge extra log lines.
- **DoS**: covered by the chunked capture.
- **Docs**: the consumer guide for `TENT_OUTPUT_GUARD` states that the `log` excerpt may contain sensitive data and that `LOG_LEVEL=info` or higher drops it while keeping the byte-count line.
- Nothing is logged in modes `discard` (the default) and `off`.

### Backward compatibility

The only direct output in `source/source` is `ResponseSender::send()`'s `echo $response->body()`; no built-in handler streams or writes to the output on its own, so nothing shipped with Tent is affected.

| Who | Today | After (default `discard`) | Breaking? |
| --- | --- | --- | --- |
| Production image (`display_errors = Off` since #329) | Stray `echo` / BOM corrupts the response | Clean response | No, it is the fix |
| Source tarball with `display_errors = On` | Warnings visible in the response, headers lost | Warnings no longer in the response, response clean | Intended, but visible: called out in the release note |
| Development images | Warnings visible | Unchanged: they set `TENT_OUTPUT_GUARD=off` (see Scope) | No |
| Custom middleware deliberately `echo`ing / `var_dump`ing for debugging | Output visible, response corrupted | Output dropped (logged in mode `log`) | Yes for that workflow; escape hatch `TENT_OUTPUT_GUARD=off` |
| Custom middleware using its own `ob_*` correctly | Works | Works: nested buffers unwound down to the base level | No |
| Custom middleware calling `header()` directly | Works only if nothing was printed before | Always works | No; still unsupported |
| Custom handler writing straight to the output (streaming) | Unsupported, but worked | Output swallowed | Yes for anyone doing it; already unsupported |

Decisions:

1. `discard` stays the default. Both breaking rows are unsupported or debug-only workflows, each with a one-variable escape hatch (`off`).
2. No deprecation period and no opt-in phase: an `off` default would leave the corruption path open for the source-tarball deployments this issue exists to protect.
3. Consumer docs: `docs/creating-middlewares.md` and `docs/request-handlers.md` gain a short "Output" note: every byte must go through the `Response`; anything printed directly is discarded unless `TENT_OUTPUT_GUARD=off`; `TENT_OUTPUT_GUARD=log` helps locate the culprit.
4. Release note: the repository has no CHANGELOG, so the PR and the release description must state "stray output is now discarded by default; set `TENT_OUTPUT_GUARD=off` to restore the previous behaviour".

### Implementation notes

- `index.php` requires `lib/service/OutputGuard.php` itself, before `loader.php`. Also register it in `source/source/loader.php`, in the `lib/service/` group next to `RequestProcessor.php` (the second `require_once` is a no-op), so the loader stays the complete class list for tests and tooling.
- `OutputGuard.php` must have no load-time dependency: no top-level code, no constant or class reference evaluated at load. `Logger` is only touched inside `discard()`.
- `ResponseSender`, `RequestProcessor` and the handler chain stay untouched. The change is confined to `index.php`, the new class and the loader.
- `index.php` gains a `use` statement and three executable pieces: the early `require_once` of `OutputGuard.php` with `$guard` creation and `start()`, and the `try`/`finally`. `send_response()` keeps its signature. There is no bare `ob_start()`.
- Unlike #329, this change is inside `source/source`, so it ships in both the Docker image and the source tarball built from the same directory.
- The guard must not be inserted into the middleware chain: a middleware runs after `configuration/configure.php` has already been loaded, which is one of the sources it has to cover.
- Documentation: `docs/agents/architecture.md` for the entry-point lifecycle. In `docs/guides/tent/reference.md`:
  - a new `TENT_OUTPUT_GUARD` section (modes, default, the `log` lines and the sensitivity of the excerpt);
  - extend "Source-tarball deployments" with the environment propagation options (mod_php `SetEnv` / `.htaccess`, `/etc/apache2/envvars`, PHP-FPM `env[...]`), covering both `TENT_OUTPUT_GUARD` and `LOG_LEVEL`, which has the same propagation story and is undocumented for the tarball today;
  - replace "A code-level protection which does not depend on these settings is planned in issue #335" with a link to the new section;
  - qualify the fatal-error line in "PHP error output": 500 with an empty body with `display_errors = Off`, 200 with an empty body with `display_errors = On` (see #340).
- Pitfall: if the early `require_once` in `index.php` is forgotten, the failure is a fatal `Class not found` on every request, not a test failure.

### Testing

`source/tests/unit/lib/service/OutputGuardTest.php`, PHPUnit. The repository has only a unit suite, so this file is the automated gate.

Approach:

- **Real buffers, no doubles.** Tests call `start()`, `echo` stray content, call `discard()`, then assert `ob_get_level()` is back to its value before `start()` and that nothing leaked (`expectOutputString('')`). Because `start()` records the base level, PHPUnit's own output buffer is never touched, and PHPUnit's risky-test check on unclosed buffers catches any leak for free. `capture()` is public and is also exercised directly with chunks.
- **Logs.** `Logger::setInstance(new CapturingLoggerInstance())` (`source/tests/support/log/`) where log lines are asserted; `NullLoggerInstance` elsewhere, following the repository convention.
- **Environment.** `fromEnvironment()` tests set `putenv('TENT_OUTPUT_GUARD=…')` and restore the previous value in `tearDown()`.

Cases:

- `fromEnvironment()` maps unset, empty, `off`, `log`, `discard` and an unknown value to the expected mode.
- An unknown value produces the `unknown TENT_OUTPUT_GUARD value` `warn` line at `discard()`, in addition to discarding; a valid value produces none.
- `start()` with mode `off` opens no buffer and leaves `ob_get_level()` unchanged.
- `discard()` drops the buffered content (nothing reaches the test's output) and the buffer level returns to the base level.
- `discard()` in mode `log` with non-empty content writes a `warn` line carrying only the byte count and a `debug` line carrying the excerpt, captured by `CapturingLoggerInstance`.
- The excerpt is capped at 200 bytes with the `…(truncated)` marker, and newlines / control characters are escaped (`\n`, `\x00`), so one stray output can never produce more than the two expected log lines.
- Modes `discard` and `off` never write a log line.
- `discard()` writes nothing when the buffer is empty, in any mode.
- Calling `discard()` twice is safe and the second call does nothing.
- `capture()` always returns `''`, counts every byte it receives, and keeps only the bounded excerpt, whatever the volume (feed it several chunks larger than the excerpt).
- `start()` records the level present before it opens its buffer; a buffer opened below that level (as PHPUnit's own) survives `discard()`.
- When the guard's buffer has been closed by user code before `discard()`, `discard()` touches no buffer and, in mode `log`, writes the early-close `warn` line.
- `discard()` after the guard is closed (simulating `ResponseSender::send()` throwing) is a no-op.
- A nested buffer opened between `start()` and `discard()` is unwound too.

#### Entry point (`index.php`)

There is no integration suite and no harness driving requests through the Apache container, and `index.php` itself is not unit-testable (fixed `__DIR__`-relative configuration path, headers invisible under the CLI). A minimal ad-hoc harness here would be fragile and overlap with #334, so:

- **Automated**: the end-to-end scenario is added to the scope of #334 (comment posted there): a middleware or `configure.php` emitting a warning or an `echo`; the client still receives the upstream status, the upstream headers and a clean body; with `TENT_OUTPUT_GUARD=off` the old behaviour is reproduced.
- **Manual, for this issue's PR**: in the dev stack, with `TENT_OUTPUT_GUARD=discard` overriding the dev default `off`, mount a `configure.php` whose middleware does `echo "stray";` and `trigger_error('x', E_USER_WARNING)`; `curl -i` a proxied route and check that the status and headers match the upstream and the body has no prefix. Repeat with `TENT_OUTPUT_GUARD=log` and check the `warn` / `debug` lines in the container logs, then with `off` and check the old corruption is back.

## Benefits

- Response integrity no longer depends on the PHP ini: Docker images and source-tarball deployments get the same protection with no configuration.
- Upstream status and headers survive warnings, deprecations, BOMs and stray `echo`s from mounted configuration and custom middlewares.
- Warnings no longer leak server paths and internals to clients when `display_errors` is on.
- Bounded memory and an opt-in, escaped diagnostic (`TENT_OUTPUT_GUARD=log`) to locate the culprit.
