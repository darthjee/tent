# Product-dev-extending Plan: OutputGuard: discard buffered output and emit a 500 on fatal errors that skip finally

Main plan: [plan.md](plan.md)

## Shared contracts

You can rely on `tent` producing what [plan.md](plan.md#shared-contracts) describes:

- modes (`off` unchanged);
- the forced `display_errors = 0` / `log_errors = 1` in `log` / `discard`;
- the 500 shape (`Internal Server Error`, `text/plain`, `Cache-Control: no-store`, queued headers dropped);
- when it is sent (request never reached the end, or a fatal after it with headers unsent);
- the exact log lines (error level without the message text, message at debug);
- the two known limitations (background-refresh fatals, user shutdown functions registered later).

Describe those facts; do not invent other behavior.

## Implementation Steps

### Step 1 — Operator reference (`docs/guides/tent/reference.md`)

- **Stray output** (~line 179): replace "It works with any `display_errors` value" with the new behavior. In `log` / `discard` the guard also sets `display_errors = 0` (and `log_errors = 1` when it was off) and turns any request failure into a 500: engine fatal, uncaught or swallowed exception, `exit()`, out of memory. Name the 500's exact status, headers and body, and state that the error message never reaches the client.
- **`TENT_OUTPUT_GUARD`** (~line 181): describe, per mode, the failure behavior and the log lines, with a short example showing the error and debug lines. State that `off` leaves failures, and `display_errors`, to PHP. Add the two known limitations.
- **PHP settings** (~lines 237–239 and 277): the dev and test images "keep `display_errors` on". Say that with the guard active it is forced off for requests served through `index.php`, so diagnostics go to the log. The `zz-local.ini` debug recipe still needs `TENT_OUTPUT_GUARD=off`, and that is now also what keeps `display_errors = On` effective.
- Mention that error reporters set up in `configure.php` (`set_exception_handler`, `register_shutdown_function`) keep working and that their output is dropped.

### Step 2 — Extension guide (`docs/creating-middlewares.md`)

- Around line 415, the bullet saying PHP warnings "shown by `display_errors`" are discarded: with the guard active, `display_errors` is now off, so warnings go to the log instead of being printed and dropped.
- Add a bullet: an exception (or fatal) escaping a custom middleware, matcher or handler makes tent answer `500 Internal Server Error` with `Cache-Control: no-store`, never the exception text. The failure is logged by `OutputGuard` (type and `file:line` at error level, the message at debug). Point to the reference section.
- Verify against a running stack, per your agent instructions. Use a throwaway middleware that throws `RuntimeException('marker')`, wired in a throwaway `configure.php` rule, then run `docker compose run -e TENT_OUTPUT_GUARD=discard --service-ports tent_app`. Confirm the 500, the body, the `no-store` header, the absence of `marker` in the body and its presence at debug in the log. Remove the throwaway code afterwards.

## Files to Change

- `docs/guides/tent/reference.md`: Stray output, `TENT_OUTPUT_GUARD`, PHP settings.
- `docs/creating-middlewares.md`: warnings bullet, and a new failure bullet.

## Notes

- Documentation commits are separate from the code commits.
- Do not touch `docs/agents/` or `README.md`: those are architect scope (listed in `plan.md`).
- Verify only after `tent`'s steps are in the working tree, since the behavior doesn't exist before them.
