# Add the constants and helpers for partial failures to run.sh

Prepare `harness/run.sh` for the new triggers without changing any existing check.

## What to do

1. **Header comment**: add a paragraph. Requests that send their head and then fail (`/__harness/fail/flush-<kind>`, `/__harness/fail/stream-<kind>`) must be left as they were sent: the trigger's head, an exact body, nothing appended, no leak, and the guard's "headers already sent, response left as is" log line.
2. **Constants**, next to `FAILURE_TRIGGERS`:
   - `PARTIAL_TRIGGERS=(flush-exception flush-error flush-fatal flush-oom flush-swallow flush-exit stream-exception stream-error stream-fatal stream-oom)`.
   - `PARTIAL_SERVICES="tent_harness tent_harness_log tent_harness_dev_guard"`, the only services allowing them (see `docker-compose.yml`).
   - `PARTIAL_STATUS=203`, `PARTIAL_HEADER='x-tent-harness-partial'` (normalised lower case, as `normalise_headers` prints it).
   - `PARTIAL_BODY='tent harness partial body'`, mirroring `SmokeOutputMiddleware::PARTIAL_BODY` without its trailing newline, the same way `MARKER` is mirrored. The expected body file is written with that newline.
   - `GUARD_FAILED_SENT_PATTERN='\[ERROR] OutputGuard request failed: [^ ]+ in [^ ]+:[0-9]+; headers already sent, response left as is$'`.
   - `GUARD_ENDED_SENT_PATTERN='\[ERROR] OutputGuard request ended before the response was sent; headers already sent, response left as is$'`.
   - `GUARD_EARLY_CLOSE_TEXT='OutputGuard buffer was closed before the response was sent'`.
3. **Helpers**:
   - `family_of <trigger>` prints `flush` or `stream`.
   - `kind_of <trigger>` prints the part after the first `-`.
   - `raises_php_error`, `leak_token` and `log_token` are called with the kind, unchanged.
4. **Expected bodies**: once, near the fixtures, write `$TMP/partial.flush.body` (empty) and `$TMP/partial.stream.body` (`PARTIAL_BODY` plus `\n`), so that `expect_body` can compare byte for byte.
5. **`expect_single_head`**: the raw response (`${RESPONSE}.raw`) holds exactly one line starting with `HTTP/`. This proves no second status line or header block was emitted. Count with `grep -a -c '^HTTP/'`, guarded against `pipefail` the way the other helpers are.

## Files to Change

- `harness/run.sh`: header comment, constants, `family_of`/`kind_of`, the expected body files, and `expect_single_head`.
