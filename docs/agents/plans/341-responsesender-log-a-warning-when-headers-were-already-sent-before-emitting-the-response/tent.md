# Tent Plan: ResponseSender: log a warning when headers were already sent before emitting the response

Main plan: [plan.md](plan.md)

## Shared contracts

Produces the log line (via `Logger::warn`):

```text
ResponseSender headers already sent (output started at <file>:<line>); status <code> and <n> headers dropped
```

`<file>` escaped (`\n`, `\r`, `\t`, `\xNN`); empty `<file>` → `unknown location` in place of `<file>:<line>`; `<code>` is the clamped status; `<n>` the header count. Never log header values.

## Implementation Steps

### Step 1 — Headers-sent check in ResponseSender

- Add a third optional constructor parameter `?callable $headersSentChecker = null`: a callable taking no argument and returning `array{0: bool, 1: string, 2: int}` (sent, file, line). Default: `function (): array { $sent = headers_sent($file, $line); return [$sent, (string) $file, (int) $line]; }`. Document it in the class and constructor docblocks like the existing emitters.
- In `send()`, after clamping the code, call the checker. When `sent` is true: `Logger::warn(...)` with the contract message, skip `statusEmitter` and every `headerEmitter` call, then `echo $response->body()`. Otherwise behave exactly as today.
- Escaping: implement a private escape mirroring `OutputGuard::escape()`. Do not make `OutputGuard` depend on a new class (it is loaded before `loader.php`); duplicating the small regex in `ResponseSender` is acceptable. If a shared helper is preferred, it must be required by `OutputGuard.php` itself and have no dependencies.
- `index.php` stays untouched (default constructor).

### Step 2 — Unit tests

In `ResponseSenderTest`, build the sender in `setUp()` with a checker returning `[false, '', 0]` by default (existing tests unchanged), and capture log output (follow how other tests observe `Logger`, e.g. a `LoggerInstance` double set via `Logger::setInstance()`). Add:

- headers not sent → no warn line; status and headers emitted; body echoed;
- headers sent (`[true, '/app/x.php', 12]`) → exactly one warn line equal to `ResponseSender headers already sent (output started at /app/x.php:12); status 200 and 2 headers dropped`; no status/header emitter call; body still echoed;
- clamped status appears in the message (e.g. `0` → `500`);
- file with `"\n"`/`"\x01"` → escaped as `\n` / `\x01`;
- empty file → `(output started at unknown location)`.

## Files to Change
- `source/source/lib/service/ResponseSender.php` — checker parameter, warning, skipped emission, escape helper.
- `source/tests/unit/lib/service/ResponseSenderTest.php` — new cases above.

## CI Checks
- `source`: `make tests` (PHPUnit) and the repo's PHP lint/style checks (CI jobs for `source/`).

## Notes
- The existing docblock remark that `http_response_code()` "fails once output has started" becomes the documented reason for the skip.
- No change to `OutputGuard`, `index.php` or `ServerErrorResponder`.
