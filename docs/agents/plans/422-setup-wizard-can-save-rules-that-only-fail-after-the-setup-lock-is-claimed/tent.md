# tent Plan: Setup wizard can save rules that only fail after the setup lock is claimed

Main plan: [plan.md](plan.md)

## Shared contracts

Produce the `400` shapes described in [plan.md](plan.md#shared-contracts): `details` only when
rules cannot be built, `rule` as a zero-based integer index, and no non-`InvalidArgumentException`
message in the response.

## Implementation Steps

### Step 1 — Add a rule build validator
Create `Tent\Service\RuleBuildValidator`, which takes the decoded `rules` array and returns the
list of `{rule, message}` failures (empty when all build). For each entry, in `array_values()`
order so `rule` is always an integer:

- `Rule::build($rule)->handler()`, which also builds the middlewares. `Rule::build` alone is lazy
  and builds nothing.
- `RequestMatcher::buildMatchers($rule['matchers'] ?? [])`, since `Rule::matchers()` is private
  and lazy.

Nothing is registered in `Configuration`. Catch `InvalidArgumentException` and keep its message.
Catch any other `\Throwable`, log it with `Logger::warn` and use `rule could not be built`. Check
every rule, without stopping at the first failure. Add the file to `loader.php` after the classes
it uses. Unit test it.

### Step 2 — Validate before claiming the lock
In `SetupConfigureRequestHandler::processsRequest`, after `isValidConfiguration` and before the
`fopen(..., 'x')`, run the validator. On failures, return `400` with `error` and `details`. Update
the class docblock, which describes the write contract.

Cover in the handler test: blank and invalid redirect pattern, invalid and blank `mode`, unknown
handler type, unknown matcher type, unknown class, missing required attribute, and several broken
rules at once. Each must leave no lock marker and no `configuration.json`. Assert that a
`TypeError` message is not leaked, and that the `wizard_rules.json` fixture is still accepted.

## Files to Change
- `source/source/lib/service/RuleBuildValidator.php` — new validator
- `source/source/loader.php` — require it
- `source/source/lib/request_handlers/SetupConfigureRequestHandler.php` — validate, `details`
- `source/tests/unit/lib/service/RuleBuildValidatorTest.php` — new tests
- `source/tests/unit/lib/request_handlers/SetupConfigureRequestHandlerTest.php` — `400` cases

## CI Checks
- `source`: `docker compose run --rm tent_tests composer tests` (CI job: PHPUnit)
- `source`: `docker compose run --rm tent_tests composer lint` (CI job: lint)

## Notes
- Do not add checks to any `build` method: existing `configure.php` installs rely on them.
- Blank values that build (`location`, `host`, ...) are the wizard's job, not the server's.
- A missing required attribute raises a PHP warning before the `TypeError`. `OutputGuard` discards
  it from the response; make sure the tests tolerate it.
- Do not change `wizard_rules.json`: CI compares it with the frontend copy.
