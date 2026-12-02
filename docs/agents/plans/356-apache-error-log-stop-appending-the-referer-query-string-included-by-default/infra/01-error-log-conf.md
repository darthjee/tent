# Error-log conf, env var validation and Dockerfile

Add the `safe` error-log format to the published image, switchable by `TENT_ERROR_LOG_FORMAT`.

1. **`dockerfiles/tent/apache/00-tent-error-log.conf`** (new), modelled on `00-tent-access-log.conf`:

   ```apache
   # Tent error-log presets. Selected by TENT_ERROR_LOG_FORMAT (validated in envvars).
   # safe: Apache's stock fields without the ", referer: <value>" suffix.
   # stock: no ErrorLogFormat, so Apache uses its compiled-in format.
   Define tent_error_log_${TENT_ERROR_LOG_FORMAT}
   <IfDefine !tent_error_log_stock>
   ErrorLogFormat "[%{u}t] [%-m:%l] [pid %P] %7F: %E: [client\ %a] %M"
   </IfDefine>
   ```

   The string is the issue's non-normative starting point. Constraints that are fixed: `[pid %P]` with no `:tid` (the image runs `mpm_prefork`), no `%{Referer}i`, only the default (unnamed) format — never `ErrorLogFormat connection` / `request`. Adjust the rest until step 02's differential case is byte-identical: `%7F: ` must only appear at `LogLevel debug`, `%E: ` only for a non-zero APR status, and `[client ...] ` must disappear on lines with no client (AH00163 startup line). Every line must still start with `[`.

2. **`dockerfiles/tent/apache/envvars-tent.sh`**: append a second block after the access-log one, same shape:

   ```sh
   # Tent: validate TENT_ERROR_LOG_FORMAT (presets only).
   case "${TENT_ERROR_LOG_FORMAT:-}" in
     ""|safe) export TENT_ERROR_LOG_FORMAT=safe ;;
     stock) export TENT_ERROR_LOG_FORMAT ;;
     *) echo "TENT_ERROR_LOG_FORMAT: invalid preset '${TENT_ERROR_LOG_FORMAT}' (accepted: safe, stock)" >&2; exit 1 ;;
   esac
   ```

3. **`dockerfiles/tent/Dockerfile`**: add `COPY --from=tent-assets apache/00-tent-error-log.conf /etc/apache2/conf-enabled/00-tent-error-log.conf` right after the access-log `COPY`, and mention the error-log presets in the comment above the `COPY` block. In C-locale order the file sorts after `00-tent-access-log.conf` and before `zz-tent-1-overrides.conf`, so `tent.d/` drop-ins still win. The existing `apache2ctl -t` validates it with the default `safe`.

## Files to Change
- `dockerfiles/tent/apache/00-tent-error-log.conf` — new: the `safe` `ErrorLogFormat`, skipped when `TENT_ERROR_LOG_FORMAT=stock`.
- `dockerfiles/tent/apache/envvars-tent.sh` — validate and default `TENT_ERROR_LOG_FORMAT`.
- `dockerfiles/tent/Dockerfile` — copy the new conf into `conf-enabled`; update the comment.
