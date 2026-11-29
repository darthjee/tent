# OutputGuard seams, ini override and shutdown registration

Extend `OutputGuard`'s constructor with the injectable side effects listed in [tent.md](../tent.md#shared-contracts), and make `start()` prepare the failure path.

- New optional constructor parameters, each stored as a property with the default described in `tent.md`:
  - `$shutdownRegistrar`, `$iniGet`, `$iniSet`, `$headersSent`;
  - `$responder` (`?ServerErrorResponder`);
  - `$loggerAvailable`, `$fallbackLog`.

  `fromEnvironment()` keeps building `new self($mode)` / `new self(self::MODE_DISCARD, $raw)`.
- `start()`, still a no-op in `MODE_OFF` or when already started, now does, in order:
  1. `($this->iniSet)('display_errors', '0')`;
  2. if `!filter_var(($this->iniGet)('log_errors'), FILTER_VALIDATE_BOOLEAN)`, then `($this->iniSet)('log_errors', '1')`;
  3. reserve memory: `$this->reserve = str_repeat(' ', 32768)` (a private `?string`, constant `RESERVE_BYTES = 32768`);
  4. the existing `ob_get_level()` / `ob_start()`;
  5. `($this->shutdownRegistrar)(fn () => $this->handleShutdown(error_get_last()))`. Add a stub `handleShutdown()` here if step 03 is a separate commit, so this compiles.
- Introduce a private `log(string $level, string $message): void`. If `($this->loggerAvailable)()` is true it calls `Logger::{$level}($message)` (`warn` / `debug` / `error`). Otherwise it calls `($this->fallbackLog)('[' . strtoupper($level) . '] ' . $message)`, the same format as `LoggerInstance` (`lib/log/LoggerInstance.php:74`). Route `reportEarlyClose()`, `reportDiscarded()` and `reportInvalidValue()` through it.
- Update the class docblock: the guard now sets `display_errors` and `log_errors` in `log` / `discard`, and delegates the failure response to `ServerErrorResponder`.

Tests (`OutputGuardTest`):

- Add a helper that builds a guard with a recording registrar, recording `iniSet`, a stubbed `iniGet`, `headersSent` returning `false`, a responder with recording closures, and a capturing fallback. Move the existing tests that call `start()` onto it, so the PHPUnit process never gets a real shutdown function or ini change.
- `start()` in `discard` and `log`:
  - one registration;
  - `display_errors` set to `'0'`;
  - `log_errors` set to `'1'` when `iniGet` returns `''` or `'0'`, and not touched when it returns `'1'` or `'On'`.
- Calling `start()` twice still gives one registration and one buffer.
- `MODE_OFF`: no registration, no `iniSet` call, no buffer.
- Logger fallback: with `loggerAvailable` returning `false`, `MODE_LOG` stray-output lines go to the fallback sink as `[WARN] …` / `[DEBUG] …`.

## Files to Change

- `source/source/lib/service/OutputGuard.php`: constructor seams, `start()` changes, `log()` helper, docblocks.
- `source/tests/unit/lib/service/OutputGuardTest.php`: helper, migrated existing tests, new `start()` / fallback tests.
