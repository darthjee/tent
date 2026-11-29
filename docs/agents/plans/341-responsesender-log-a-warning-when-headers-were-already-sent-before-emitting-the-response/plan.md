# Plan: ResponseSender: log a warning when headers were already sent before emitting the response

Issue: [341-responsesender-log-a-warning-when-headers-were-already-sent-before-emitting-the-response.md](../../issues/341-responsesender-log-a-warning-when-headers-were-already-sent-before-emitting-the-response.md)

## Overview

`ResponseSender::send()` gains an injectable headers-sent checker. When output has already started, it logs one escaped `warn` line naming where output started, the status and the number of headers dropped, skips the status/header emitters and still echoes the body. The end-to-end harness asserts the line on the guard-off production service and its absence on the guarded ones; that service's `LOG_LEVEL` is raised to `warn` so the line is not filtered out.

## Agents involved

- [tent](tent.md)
- [infra](infra.md)
- [harness](harness.md)

## Shared contracts

Log line written by `ResponseSender` through `Tent\Log\Logger::warn()` (the `LoggerInstance` prefixes it with `[WARN] `):

```text
ResponseSender headers already sent (output started at <file>:<line>); status <code> and <n> headers dropped
```

- `<file>`: control characters escaped as `\n`, `\r`, `\t`, `\xNN`; the whole `<file>:<line>` becomes `unknown location` when `<file>` is empty.
- `<code>`: the status after clamping (invalid → `500`); `<n>`: `count($response->headers())`.
- Harness match text (stable substring, path-independent): `ResponseSender headers already sent (output started at ` and `SmokeOutputMiddleware.php:`.

Compose: `tent_harness_off` runs with `LOG_LEVEL: warn` (was `error`); every other harness service unchanged.
