# Failure path assertions in run.sh

Add the failure-path loop after the existing `REQUEST_PATHS` loop, leaving that loop untouched.

- **Inputs:**
  - `FAILURE_TRIGGERS=(exception error fatal oom swallow exit)`;
  - `MARKER='tent-harness-marker-5e1f'`, plus per-trigger leak tokens: `exception`/`swallow`/`exit` → the marker, `error` → `Harness\DoesNotExist`, `fatal` → `Maximum execution time`, `oom` → `Allowed memory size`.
- **No upstream reference** for failure paths: the expected body is the fixture from step 02.
- **Timeout:** failure-path requests use curl `--max-time 10`. Add an optional max-time argument to `fetch`, or a variant of it; normal paths keep `--max-time 30`.
- For each trigger, the services that allow it are `tent_harness`, `tent_harness_log`, `tent_harness_dev_guard` and `tent_harness_dev_off`, plus `tent_harness_off` for `exception` only. Snapshot stderr before the request (as `check_service` does), request `/__harness/fail/<trigger>`, and assert per service:
  - **`tent_harness`, `tent_harness_log`, `tent_harness_dev_guard` (clean 500):**
    - `expect_status 500`;
    - body byte-identical to the fixture (`body is the server error fixture`);
    - `Content-Type: text/plain` and `Cache-Control: no-store` present;
    - upstream headers absent (`Set-Cookie`, an upstream-looking `Content-Type`);
    - body free of the leak token, `Fatal error`, `Uncaught`, `/var/www` and `Stack trace`.
    - Add these as new `check_*` / `expect_*` functions next to the existing ones.
  - **`tent_harness` stderr** (`LOG_LEVEL: error`), on the delta via `expect_new_stderr_line`:
    - exactly one new `OutputGuard` error-level line;
    - for `exception`/`error`/`fatal`/`oom`, it matches `OutputGuard request failed: \S+ in \S+:\d+; answered 500`;
    - for `swallow`/`exit`, it is exactly `OutputGuard request ended before the response was sent; answered 500`;
    - the marker never appears in an `OutputGuard` line;
    - for `exception`/`error`/`fatal`/`oom`, PHP's own `PHP Fatal error` line is present: `log_errors = On` in `dockerfiles/tent/php/tent.ini`, so diagnostics are not lost. That PHP line may carry the marker, which is expected.
  - **`tent_harness_log` stderr** (`LOG_LEVEL: debug`):
    - the same error-level line;
    - for `exception`/`error`/`fatal`/`oom`, an `OutputGuard failure message:` debug line, which carries the marker for `exception`;
    - for `swallow`/`exit`, the `OutputGuard discarded <n> bytes of stray output ...` warn line and an `OutputGuard stray output excerpt:` debug line carrying the marker;
    - no `ResponseSender` "headers already sent" warning (`expect_no_sender_warning`).
  - **`tent_harness_dev_guard`:** status and body checks only. Its stderr is no contract, because `log_errors` is not configured in the dev image.
  - **`tent_harness_off`, `tent_harness_dev_off` (negative controls):** containment only, in the spirit of `check_corrupted_response`. The stray echo is in the body; on the dev image, the PHP diagnostic text (`Fatal error` / `Uncaught` or the leak token) is in the body too. Do not assert exact bytes.
- Every check reports through `pass` / `fail`, with `REQUEST_PATH` set to the failure path, so `PASS <service> /__harness/fail/<trigger> <check>` lines and `FAIL` evidence work unchanged.
- Update the header comment of `run.sh` to describe the failure paths.

## Files to Change

- `harness/run.sh` — `FAILURE_TRIGGERS`, leak tokens, `fetch` max-time, new `check_*` / `expect_*` functions, and the failure loop.
