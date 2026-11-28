# Tent Plan: Guard index.php against stray output before ResponseSender emits headers

Main plan: [plan.md](plan.md)

## Shared contracts

- `TENT_OUTPUT_GUARD` = `off` | `log` | `discard` (default `discard` for unset/empty/whitespace; unknown values behave as `discard` and write the unknown-value `warn` line). Read with `getenv()`, then `trim()` + `strtolower()`.
- Log lines: exactly the strings given in [plan.md](plan.md#shared-contracts). The tests assert them.

## Steps

- [01 — OutputGuard class](tent/01-output-guard-class.md)
- [02 — Entry point and loader](tent/02-entry-point-and-loader.md)
- [03 — Unit tests](tent/03-unit-tests.md)

## CI Checks

- `source`: `composer coverage` (CI job: `unit_test`), run in the `tent_tests` container (`docker compose run tent_tests composer tests:unit`)
- `source`: `composer lint` (CI job: `checks`)

## Notes

- `source/composer.json` autoloads `source/lib/` (PSR-4 + classmap), so the tests find the class without changes. Runtime has no autoload, hence the explicit `require_once`s in step 02.
- `ResponseSender`, `RequestProcessor` and the handler chain stay untouched.
- Pitfall: forgetting the early `require_once` in `index.php` causes a fatal `Class not found` on every request, which no unit test catches. Check by loading the dev app after step 02.
