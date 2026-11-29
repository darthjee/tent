# Same-connection follow-up and gating check

- **Follow-up on the same connection.** For each failure request on a guard service, send the failure path and `http://<service>/json` in **one curl invocation**, over one keep-alive connection, so that both requests are served by the same Apache prefork child.
  - Use `--write-out` with `%{num_connects}` (and `%{http_code}`) per URL, and keep each response separate: either `--next` with separate `-o` / `-D` outputs, or `-o file1 -o file2` plus `-D` files per URL.
  - Assert, for the second URL:
    - `num_connects` is `0`, otherwise `fail "connection reused" "connection not reused"`;
    - the `/json` response equals the upstream `/json` reference byte for byte (status, body, ordered headers) via `check_clean_response`. Fetch that reference once from httpbin at the start of the loop.
  - This can merge with step 03's request: one curl call yields the failure response, checked as in step 03, plus the follow-up.
  - **Fallback:** if Apache closes the connection after the 500 in practice (prove it with a run), drop the "same worker" claim. Keep the follow-up as `service still healthy`, a separate request, and report the change so the docs can say so.
- **Gating check.** On `tent_harness_off` (`TENT_HARNESS_FAIL: "exception"`), request `/__harness/fail/fatal` and assert it was proxied: `expect_status 404` and a body equal to httpbin's own answer for that path. This is the one place where an httpbin reference for a failure path is fetched. Report it as, for example, `PASS tent_harness_off /__harness/fail/fatal trigger refused when not allowed`.

## Files to Change

- `harness/run.sh` — multi-URL fetch helper, follow-up assertions, gating check.
