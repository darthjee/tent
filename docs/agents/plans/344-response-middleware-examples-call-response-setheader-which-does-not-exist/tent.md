# Tent Plan: Response middleware examples call Response::setHeader(), which does not exist

Main plan: [plan.md](plan.md)

## Shared contracts

You produce `Tent\Models\Response::setHeader(string $name, string $value): string` exactly as specified in [plan.md](plan.md#shared-contracts): CR/LF stripped from name and value; `\InvalidArgumentException` on empty name; replace-all with case-insensitive name matching on the text before the first `:` (trimmed); lines without `:` and other headers are kept in order; append `"$name: $value"`; re-index with `array_values`; return the sanitized value.

## Steps

- [01 — Add Response::setHeader()](tent/01-add-response-setheader.md)
- [02 — Unit tests for Response::setHeader()](tent/02-unit-tests.md)
- [03 — Regression test for the documented example middleware](tent/03-regression-test-documented-example.md)

## CI Checks

- `source`: `composer coverage` (CI job: `unit_test`)
- `source`: `composer lint`, which runs phpcs and phpmd (CI job: `checks`)

## Notes

- Repeated `Set-Cookie` lines collapse to one by design. Say so in the docblock.
- Do not touch `AllowedHeaderFilter`, `ExcludedHeaderFilter` or `RedirectMiddleware`.
- The PR description should mention the only theoretical BC risk: a developer's own `Response` subclass that already declares an incompatible `setHeader()`.
