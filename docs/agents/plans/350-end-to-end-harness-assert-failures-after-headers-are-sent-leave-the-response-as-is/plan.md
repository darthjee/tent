# Plan: End-to-end harness: assert failures after headers are sent leave the response as is

Issue: [350-end-to-end-harness-assert-failures-after-headers-are-sent-leave-the-response-as-is.md](../../issues/350-end-to-end-harness-assert-failures-after-headers-are-sent-leave-the-response-as-is.md)

## Overview

The end-to-end harness gains two families of failure triggers in `SmokeOutputMiddleware`, both of which send the head before failing. `flush-<kind>` sends it with a bare `flush()` and leaves the guard's buffer intact. `stream-<kind>` unwinds the guard's buffer, echoes a partial body and flushes. A new `check_partial_failure` in `harness/run.sh` proves, against the production image, that the guard's "headers already sent, response left as is" branch leaves the response alone: the trigger's head, an exact body, nothing appended, no leak, the guard's log line, and a healthy service afterwards. The change is harness-only: nothing under `source/` or `dockerfiles/` changes.

## Agents involved

- [infra](infra.md): allows the new triggers on the guarded harness services in `docker-compose.yml`.
- [harness](harness.md): adds the triggers to `SmokeOutputMiddleware` and the assertions to `harness/run.sh`.

The documentation in `docs/agents/dev-app.md` is owned by `architect`, which updates it once the harness work is done (see Notes).

## Shared contracts

### Trigger names

Each trigger is requested as `GET /__harness/fail/<trigger>` and fires only when its exact name is listed in `TENT_HARNESS_FAIL`.

- `flush-<kind>` for `<kind>` in `exception`, `error`, `fatal`, `oom`, `swallow`, `exit`.
- `stream-<kind>` for `<kind>` in `exception`, `error`, `fatal`, `oom` (no `swallow` or `exit`).

### `TENT_HARNESS_FAIL` per service

The services allowing the new triggers are `tent_harness`, `tent_harness_log` and `tent_harness_dev_guard`. Their value becomes exactly:

```
exception,error,fatal,oom,swallow,exit,flush-exception,flush-error,flush-fatal,flush-oom,flush-swallow,flush-exit,stream-exception,stream-error,stream-fatal,stream-oom
```

`tent_harness_off` (`exception`) and `tent_harness_dev_off` (the six existing triggers) are unchanged. They list no `flush-*` or `stream-*` item, so those paths are proxied there.

### Head and body sent by the triggers

The middleware and `run.sh` both rely on these values:

- Status `203`.
- `Content-Type: text/plain`. PHP appends its default charset, so the client sees `text/plain;charset=UTF-8`.
- `X-Tent-Harness-Partial: flush` for the `flush-` family, `X-Tent-Harness-Partial: stream` for the `stream-` family.
- The partial body, `stream-` only, is exactly `tent harness partial body\n` (26 bytes). `SmokeOutputMiddleware::PARTIAL_BODY` is the source of truth, and `run.sh` mirrors it the same way it mirrors `MARKER`. The `flush-` family writes no body.

## Notes

- **Ordering**: infra's `docker-compose.yml` change and harness's work land in the same PR. `run.sh` requests the new triggers, which return a proxied `404` until they are allowed.
- **Assumption to verify first** (harness step 01): that a bare `flush()` under mod_php makes `headers_sent()` true, with the guard's buffer still open. If it does not hold, the `flush-` family is dropped. infra then lists only the `stream-*` items, and the PR description records why.
- **Documentation (architect)**: update [End-to-end harness](../../dev-app.md#end-to-end-harness-production-image) in `docs/agents/dev-app.md`:
  - The intro paragraph mentions issue #350.
  - The service table's `TENT_HARNESS_FAIL` column reflects the new lists.
  - A new "Partial responses" subsection after "Failure paths" gives the two families, the head and body they send, the services they run on, and what is asserted on each.
  - "Reading a failure" gets entries for `status 203` with a `404` received (the trigger is not allowed), and for an exact body mismatch.
  - "Mutation checks" gets the rows that harness step 04 reports.
- **Follow-up**: #352 (report the early buffer close on the failure path) will flip the `stream-<kind>` assertion "no early-close warning" on `tent_harness_log`.
