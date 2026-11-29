# Failure triggers in SmokeOutputMiddleware

Extend `harness/configuration/SmokeOutputMiddleware.php`. It stays the only dispatch point, and `configure.php` is unchanged.

- Add `public const MARKER = 'tent-harness-marker-5e1f';`.
- In `processRequest()`, keep the existing `TENT_HARNESS_EMIT` loop first, unchanged. Then:
  - Parse the path of the request URI. Read it from the `ProcessingRequest` the middleware receives (check `source/source/lib/models/ProcessingRequest.php` / `Request.php` for the accessor) and strip the query string.
  - If the path is `/__harness/fail/<trigger>`, and `<trigger>` is listed in `TENT_HARNESS_FAIL` (comma-split, trimmed, exact match), fire it as shown below. Otherwise return the request untouched.
- Trigger steps, each terminating the request before the handler runs:

  | Trigger | Steps |
  |---|---|
  | `exception` | `throw new \RuntimeException(self::MARKER);` |
  | `error` | `new \Harness\DoesNotExist();` (an uncaught `Error`, "Class not found") |
  | `fatal` | `set_time_limit(1); while (true) {}` (a CPU busy loop; `max_execution_time` counts CPU time on Linux, so never `sleep()`) |
  | `oom` | `ini_set('memory_limit', (string) (memory_get_usage(true) + 8 * 1024 * 1024));` then grow a string by `str_repeat('x', 1024 * 1024)` in a loop |
  | `swallow` | `set_exception_handler(static function (\Throwable $e): void { echo self::MARKER, "\n"; });` then `throw new \RuntimeException(self::MARKER);` (the handler prints and does not rethrow) |
  | `exit` | `echo self::MARKER, "\n"; exit();` |

- Update the class docblock:
  - document `TENT_HARNESS_FAIL`, the path, and the six triggers;
  - restate that this class must never be placed in an image build context, because it is now an on-demand crash switch.
- Static analysis may flag the infinite loops and the unknown class. Silence them locally, with a comment explaining why the code is deliberate.
- PSR-12: run `composer lint` in `tent_tests` against the file.

## Files to Change

- `harness/configuration/SmokeOutputMiddleware.php` — `MARKER`, the `TENT_HARNESS_FAIL` parse, path recognition, the six triggers, and the docblock.
