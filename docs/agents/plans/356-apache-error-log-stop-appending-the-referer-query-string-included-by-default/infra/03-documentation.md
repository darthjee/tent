# Documentation

Document the new default and the escape hatch for consumers and agents. Wording follows the issue's "Performance & security" section.

1. **`docs/guides/tent/reference.md`**:
   - New `## Error log` section after `## Access log` (available in `darthjee/tent` from **1.5.0**; image settings, not `configuration/` rules): the `### TENT_ERROR_LOG_FORMAT` table (`safe` default, also unset/empty; `stock` = Apache's compiled-in format with the `referer:` suffix), the invalid-value message (`TENT_ERROR_LOG_FORMAT: invalid preset '<value>' (accepted: safe, stock)`), the `safe` `ErrorLogFormat` string as shipped, a before/after example line for `GET /probe?token=SMOKE` with `Referer: http://x/?ref=LEAK`, and overrides: a `tent.d/` drop-in setting `ErrorLogFormat` wins (it can only approximate the compiled-in format; use `stock` for the real one), a `VirtualHost` `ErrorLogFormat` also wins, and a consumer `conf-enabled` file sorting before `00-tent-error-log.conf` is overridden — use `tent.d/`. Warn in one line that `stock` (or a drop-in with `%{Referer}i`) reintroduces the leak. Only for the published image; no effect on `dev_tent` / `tent-test`.
   - Update the "Drop-in overrides" sentence listing what a drop-in wins over to include `TENT_ERROR_LOG_FORMAT`.
   - "What can still be logged": replace the Apache error-log item (today: neither preset nor `LogFormat` changes it) with: from 1.5.0 the default omits the `Referer`; still logged are the client address, request data inside Apache's own messages (e.g. `AH00126: Invalid URI in request GET /x?token=...`, query string included) and PHP diagnostics (messages, stack-trace argument values); `stock` or a drop-in brings the `Referer` back. Add one line: Tent still forwards `Referer` upstream, whose own logs may record it.
   - "Log access and rotation" → "Restrict access to the logs": drop "the `Referer` header (query string included)", add "the request line of malformed requests Apache rejects (query string included)", and link to the error-log section for setups using `stock`.
   - The sample error-log lines in "Stray output" / failures (~lines 218, 283) have no `referer:` and stay as they are.

2. **`docs/agents/architecture.md`**: add a `#### Apache error log` subsection next to `#### Apache access log`: `TENT_ERROR_LOG_FORMAT` (`safe`/`stock`, invalid stops Apache), the conf (`dockerfiles/tent/apache/00-tent-error-log.conf`, must sort before `zz-tent-1-overrides.conf`), and the byte-for-byte-with-stock rule enforced by `check_error_log`. Mention in the "PHP error output" paragraph that the error-log line format is set by that conf.

3. **`README.md`**: add `TENT_ERROR_LOG_FORMAT` to the environment variable list after `TENT_ACCESS_LOG_FORMAT`: Apache error-log preset of the published `darthjee/tent` image (from 1.5.0); no effect on `dev_tent`; accepted values `safe` (default) and `stock`; link to `docs/guides/tent/reference.md#error-log`.

## Files to Change
- `docs/guides/tent/reference.md` — new "Error log" section; updated "Drop-in overrides", "What can still be logged" and "Restrict access to the logs".
- `docs/agents/architecture.md` — new "Apache error log" subsection.
- `README.md` — `TENT_ERROR_LOG_FORMAT` in the environment variable list.
