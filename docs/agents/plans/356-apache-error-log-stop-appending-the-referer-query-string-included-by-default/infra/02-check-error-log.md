# check_error_log in check_image

Add an error-log contract to `scripts/build_docker_image.sh`, modelled on `CHECK_ACCESS_LOG_SH` / `run_access_log_case` / `check_access_log`, and enable it for the `tent` image only.

1. **Flag**: in `image_config`, add `CHECK_ERROR_LOG=""` to the defaults and `CHECK_ERROR_LOG=true` for `tent` (not `tent-test`, `dev_tent`, `base`). In `check_image`, call `check_error_log "$ref"` when it is set, after `check_access_log`.

2. **`CHECK_ERROR_LOG_SH`** (heredoc script, no `set -e`, failures collected): start `apache2-foreground >>/tmp/out 2>&1 &`, poll until ready (same loop as the access-log script), send `curl -H 'Referer: http://x/?ref=LEAK' 'http://localhost/probe?token=SMOKE'`, poll until Tent's `no rules matched` line (and, when `configure.php` is mounted, the `[php:warn]` line) appear among the `^\[` lines. Then, by `$EXPECT`:
   - `safe`: no `^\[` line contains `LEAK` or `x/?ref`; Tent's line matches `\[php:notice\] \[pid [0-9]+\] \[client [^]]+\] .*\[DEBUG\] \[404\] - no rules matched` and ends with the message (no trailing `, referer`); the `[php:warn]` line (PHP notice case) has no `LEAK`.
   - `stock`: Tent's line (and the `[php:warn]` line) end with `, referer: http://x/?ref=LEAK` — proves `stock` skips Tent's format.
   - `dropin`: Tent's line starts with `DROPIN `.
   - `invalid`: Apache must not become ready, and the output contains `TENT_ERROR_LOG_FORMAT: invalid preset 'bogus' (accepted: safe, stock)`.
   - `order`: no Apache run; `LC_ALL=C ls /etc/apache2/conf-enabled/` lists `00-tent-error-log.conf` before `zz-tent-1-overrides.conf` (same technique as `CHECK_PHP_LOG_LEVEL_SH`).
   For `safe` and `stock`, also print the normalised lines on stdout (between markers) for the differential comparison: Tent's request line, the `[php:warn]` line and the `AH00163` startup line, with timestamps (`^\[[^]]*\]`), pids, client ports and a trailing `, referer: .*` replaced/stripped.

3. **`run_error_log_case`** / **`check_error_log`**: like the access-log pair (no `--user`, so it runs as `app`). Create a temp dir with `tent.d/zz-test.conf` containing `ErrorLogFormat "DROPIN %M"` and a `configure.php` raising `trigger_error('tent smoke warning', E_USER_WARNING);` (chmod as in `check_php_diagnostics`). Cases:
   - `EXPECT=safe` with the `configure.php` mounted → capture normalised output A.
   - `EXPECT=safe -e TENT_ERROR_LOG_FORMAT=` (empty) → same assertions.
   - `EXPECT=stock -e TENT_ERROR_LOG_FORMAT=stock` with the `configure.php` mounted → capture normalised output B.
   - Differential: `A == B`, otherwise fail printing both (`diff`).
   - `EXPECT=dropin` with the drop-in mounted.
   - `EXPECT=invalid -e TENT_ERROR_LOG_FORMAT=bogus`.
   - `EXPECT=order`.

   Mounting `configure.php` with no rules still yields the `404 - no rules matched` debug line (verify; otherwise use a separate run without it for the Tent line).

4. The existing `check_access_log` cases must keep passing unchanged (they separate logs by the leading `[`).

## Files to Change
- `scripts/build_docker_image.sh` — `CHECK_ERROR_LOG` flag, `CHECK_ERROR_LOG_SH`, `run_error_log_case`, `check_error_log`, and the call in `check_image`.
