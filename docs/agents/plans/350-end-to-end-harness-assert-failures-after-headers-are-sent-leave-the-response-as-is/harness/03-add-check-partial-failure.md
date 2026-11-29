# Add check_partial_failure and run it on the guarded services

Add the assertions for a request that fails after its head was sent, and run them for every `PARTIAL_TRIGGERS` item on every `PARTIAL_SERVICES` service.

## What to do

`check_partial_failure <trigger> <health_reference>`, modelled on `check_failure`:

1. Unless the service is `tent_harness_dev_*`, save `stderr_log "$SERVICE" >"$TMP/stderr.before"`.
2. `request_service "$FAILURE_MAX_TIME"`. `fetch()` keeps failing the run on a non-zero curl exit, which is the clean-end check. If a kind (likely `oom`) turns out to cut the stream on the real image, do not relax it for every trigger. Report it to the architect, and relax it only for that kind, with a comment explaining why.
3. **Client view** (all three services):
   - Absences first, as in `check_clean_failure`: `expect_body_lacks` for `MARKER`, the kind's `leak_token`, `Fatal error`/`Uncaught`/`Stack trace`, and `/var/www`/`/home/app`.
   - `expect_status "$PARTIAL_STATUS"`.
   - `expect_header` for `Content-Type: text/plain`, with the expected line built with `with_php_default_charset`.
   - `expect_header` for `x-tent-harness-partial: <family>`.
   - `expect_single_head`.
   - `expect_body "$TMP/partial.<family>.body"`, labelled e.g. `body is exactly what the trigger sent`.
4. **Log**, on `tent_harness` and `tent_harness_log` only (the dev image's stderr is no contract):
   - `expect_guard_error_line` with `GUARD_FAILED_SENT_PATTERN` when `raises_php_error <kind>`, otherwise with `GUARD_ENDED_SENT_PATTERN` (`flush-swallow`, `flush-exit`).
   - **`tent_harness`**: `expect_stderr_lines_lack "no leak in guard lines" '] OutputGuard ' "$MARKER" "$token"`. When PHP raises an error, `expect_new_stderr_line "$PHP_FATAL_LINE"`; otherwise `expect_no_new_stderr_marker`.
   - **`tent_harness_log`**:
     - The same restriction on the guard error lines.
     - When PHP raises an error, `expect_new_stderr_line "$GUARD_MESSAGE_LINE"` and `expect_failure_message "$token"`.
     - The discarded-bytes warning: `GUARD_ENDED_WARN_LINE` (stray echo plus the marker line) for `flush-swallow` and `flush-exit`, `GUARD_WARN_LINE` (16 bytes) otherwise.
     - `expect_no_sender_warning`.
     - For the `stream` family, no new stderr line containing `GUARD_EARLY_CLOSE_TEXT`. That is today's behaviour, which #352 will change. Name the check so that #352 can find and flip it.
5. `check_still_healthy "$health_reference"`.

Wire it into the main flow after the `FAILURE_TRIGGERS` loop and before `check_refused_trigger`:

```bash
for trigger in "${PARTIAL_TRIGGERS[@]}"; do
  REQUEST_PATH="${FAIL_PATH_PREFIX}${trigger}"
  for SERVICE in $PARTIAL_SERVICES; do
    check_partial_failure "$trigger" "$health_reference"
  done
done
```

Keep the existing `check_failure`, `check_clean_failure`, `check_failure_log` and the `FAILURE_TRIGGERS` loop unchanged.

## Files to Change

- `harness/run.sh`: `check_partial_failure`, its call loop, and any small helper it needs (e.g. a "no new stderr line containing <text>" check, if `expect_stderr_lines_lack` on the new lines is not enough).
