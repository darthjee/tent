# Tent Plan: OutputGuard: discard buffered output and emit a 500 on fatal errors that skip finally

Main plan: [plan.md](plan.md)

## Shared contracts

`tent` produces everything listed under [Shared contracts](plan.md#shared-contracts) in `plan.md`: the modes, the ini override, when the 500 is sent, the exact 500 shape, and the exact log lines. Tests must assert those exact strings.

Internal contracts, inside `tent` only:

- `Tent\Service\ServerErrorResponder` (`source/source/lib/service/ServerErrorResponder.php`, `final`, no load-time dependency):
  - `__construct(?callable $headerRemover = null, ?callable $statusEmitter = null, ?callable $headerEmitter = null)`. The defaults are `header_remove()`, `http_response_code(int)` and `header(string)`.
  - `respond(): void` emits the sequence from `plan.md` and echoes the body.
- `Tent\Service\OutputGuard::__construct(string $mode = self::MODE_DISCARD, ?string $invalidValue = null, ?callable $shutdownRegistrar = null, ?callable $iniGet = null, ?callable $iniSet = null, ?callable $headersSent = null, ?ServerErrorResponder $responder = null, ?callable $loggerAvailable = null, ?callable $fallbackLog = null)`. Every new parameter defaults to the real PHP behavior:
  - `register_shutdown_function`, `ini_get`, `ini_set`, `headers_sent`;
  - `new ServerErrorResponder()`;
  - `fn () => class_exists(Logger::class, false)`;
  - `error_log`.

  Production code keeps calling `new OutputGuard($mode)` and `fromEnvironment()`. Tests use PHP 8 named arguments.
- `OutputGuard::handleShutdown(?array $lastError): void` is public. `start()` registers `fn () => $this->handleShutdown(error_get_last())`.

## Steps

- [01 — Add ServerErrorResponder](tent/01-server-error-responder.md)
- [02 — OutputGuard seams, ini override and shutdown registration](tent/02-guard-start-seams-and-ini.md)
- [03 — OutputGuard completion tracking and handleShutdown](tent/03-guard-handle-shutdown.md)
- [04 — index.php without finally, and loader wiring](tent/04-index-and-loader.md)
- [05 — Standalone load test](tent/05-standalone-load-test.md)

## CI Checks

- `source/`: `docker compose run --rm tent_tests composer coverage` (CI job: `unit_test`)
- `source/`: `docker compose run --rm tent_tests composer lint` (CI job: `checks`: phpcs PSR-12 plus phpmd unused code)

## Notes

- Steps 03 and 04 must land in the same PR: dropping `finally` without the shutdown handler would turn an exception into an empty 200 whenever `display_errors = On`.
- Never call the real `register_shutdown_function` / `ini_set` / `header*` from a unit test: always inject them. The existing tests construct `new OutputGuard(...)` with defaults and call `start()`. After step 02 that would register a real shutdown function and change the PHPUnit process's `display_errors`, so update those tests to inject a no-op registrar and ini setter (a small helper in the test class).
- All guard logging, including the existing `reportDiscarded()` / `reportEarlyClose()` / `reportInvalidValue()`, must go through one private `log(string $level, string $message)` that uses `Logger` when available and the fallback sink otherwise. A failure inside `loader.php` reaches `reportDiscarded()` before `Logger` exists.
- Do not touch `CacheStalenessMiddleware`: the background-refresh limitation is accepted and documented.
