# Plan: Guard index.php against stray output before ResponseSender emits headers

Issue: [335-guard-index-php-against-stray-output-before-responsesender-emits-headers.md](../../issues/335-guard-index-php-against-stray-output-before-responsesender-emits-headers.md)

## Overview

Add `Tent\Service\OutputGuard`, loaded by `index.php` before `loader.php`. It opens its own output buffer with a callback that drops everything, so no byte reaches the SAPI before `ResponseSender::send()` emits the status and headers. `TENT_OUTPUT_GUARD=off|log|discard` (default `discard`) selects the mode. The dev stack sets `off` so developers keep visible warnings, and the consumer and extension docs document the variable and the "all output goes through the `Response`" rule.

## Agents involved

- [tent](tent.md): the class, the entry point, the loader and the unit tests.
- [infra](infra.md): `TENT_OUTPUT_GUARD=off` for the dev app container.
- [product-dev-extending](product-dev-extending.md): `reference.md` and the extension guides.

## Shared contracts

- **Environment variable**: `TENT_OUTPUT_GUARD`, read once per request with `getenv()`, after `trim()` + `strtolower()`.
  - `off`: no buffer is opened; behaviour identical to the current release.
  - `log`: discard, plus log lines (below).
  - `discard`: discard silently. **Default** for unset, empty or whitespace-only values.
  - Any other value: behaves as `discard` and writes the unknown-value `warn` line on every request.
- **Log lines** (through `Tent\Log\Logger`, so they land in the SAPI error log as `[WARN]` / `[DEBUG]` messages):
  - mode `log`, non-empty stray output: `Logger::warn('OutputGuard discarded <N> bytes of stray output before the response was sent')` and `Logger::debug('OutputGuard stray output excerpt: <excerpt>')`. `<excerpt>` is the first 200 bytes, with `\n`, `\r`, `\t` written as those escapes, any other byte in `0x00-0x1F` / `0x7F` written as `\xHH`, and the suffix `…(truncated)` when more than 200 bytes were discarded.
  - mode `log`, the guard's buffer was closed by user code before `discard()`: `Logger::warn('OutputGuard buffer was closed before the response was sent; stray output may have reached the client')`.
  - unknown value, any mode it falls back to: `Logger::warn("unknown TENT_OUTPUT_GUARD value '<value>', using discard")`, with `<value>` escaped the same way as the excerpt.
  - Nothing is logged in modes `discard` and `off`, apart from the unknown-value line.
- **Fatal errors**: with `display_errors = Off` the client gets a 500 with an empty body (PHP sets it; no header was sent). With `display_errors = On` it gets a 200 with an empty body (#340).
- **Dev default**: the `tent_app` dev container runs with `TENT_OUTPUT_GUARD=off`.

## Notes

- `docs/agents/architecture.md` (architect scope, done alongside the documentation commit): add `lib/service/OutputGuard.php` to the Source Layout. Under "Key Components", add an "Entry-point lifecycle" note: guard first, `loader.php`, `configure.php`, `handleRequest()`, `discard()`, `send_response()`, with `finally`. Mention `TENT_OUTPUT_GUARD` next to the `LOG_LEVEL` paragraph.
- The PR and the release description must carry the release note: "stray output is now discarded by default; set `TENT_OUTPUT_GUARD=off` to restore the previous behaviour".
- Out of scope: fatal-error status (#340), the `headers_sent()` diagnostic (#341), the end-to-end harness (#334; the scenario was added there in a comment).
