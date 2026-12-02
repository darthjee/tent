# Issue: Apache error log: stop appending the Referer (query string included) by default

## Description

Follow-up to #314 / PR #317 (residual risk 1). Requested by the Kerghan standalone distribution (darthjee/kerghan#606), which relies on Tent defaults and sets no Apache configuration of its own.

### Scope

**In scope:** the `, referer: <value>` suffix Apache appends to error-log entries that have a request context. Since a format change removes it, the fix covers every line source at once: Tent's `Logger`, PHP notices/warnings/fatals, and Apache's own request-level messages.

**Out of scope** (deliberately kept, and still listed in `reference.md` "What can still be logged"):

- **Client address** (`[client 127.0.0.1:52822]`): kept for diagnosis and correlation with the access log, which logs `%h` too.
- **Request data inside Apache's own message text**, e.g. AH00126 `Invalid URI in request GET /x?token=...` for malformed requests. It is part of the message, not a format field, so `ErrorLogFormat` cannot remove it.
- **PHP's own diagnostics**: error messages and uncaught-exception stack traces (argument values included) whatever `LOG_LEVEL` is, as `reference.md` already warns.

Tent's own `Logger` lines are already safe on their own: they log `requestPath()` only, never the query string (`ProxyRequestHandler.php`).

## Problem

#314 (PR #317, released in 1.4.0) made the Apache **access** log safe by default: no query string, no `Referer`. The **error** log still leaks the full `Referer`, query string included.

Apache's default error-log format appends `, referer: <value>` to every entry that has a request context, including the `error_log()` lines Tent's own `Logger` writes. This happens under both `TENT_ACCESS_LOG_FORMAT` presets and with the default `LOG_LEVEL=debug`. Observed on the 1.4.0 image (from PR #317's residual risks):

```text
[php:notice] ... [client 127.0.0.1:52822] [DEBUG] [404] - no rules matched — method: GET, uri: /probe, referer: http://x/?ref=LEAK
```

OAuth `code`/`state` and password-reset `token` values travel in callback URLs and therefore in `Referer`, so they reach `docker logs` through stderr. Downstream consumers (for example Kerghan's standalone distribution) cannot be safe without configuring it themselves, which is the situation #314 set out to end.

Lowering `LOG_LEVEL` is not a fix: PHP notices and warnings raised during a request carry the same suffix.

## Expected Behavior

- After a request with `Referer: http://x/?ref=LEAK` that produces any error-log line (Tent `Logger` output at `LOG_LEVEL=debug`, or a PHP notice), no stderr line contains `LEAK` or `x/?ref`.
- The message, level and client fields are still present.
- A `tent.d/` drop-in that sets `ErrorLogFormat` overrides the default.
- `check_image` gains `check_error_log` (see Testing strategy), next to the four access-log cases from #314.
- `TENT_ERROR_LOG_FORMAT=stock` restores Apache's compiled-in format, `referer:` suffix included; an empty value behaves as `safe`; any other value makes Apache refuse to start, listing the accepted values.
- The access log and its four #314 cases are unchanged.

### Edge cases

Acceptance rule: **apart from the removed `, referer: <value>` suffix, every error-log line is byte-for-byte what stock Apache prints**, both for lines with a request context (Tent `Logger`, PHP notices) and lines without one (startup).

- **No request/client context** (e.g. AH00163 startup, AH00094): no `[client ...]` field, as in the stock output (use omit-if-empty fields, never print `[client -]`).
- **Prefork pid/tid:** the image runs `mpm_prefork`, whose stock lines read `[pid N]` with no `:tid` suffix; the format must not add one.
- **Only the default format:** do not set `ErrorLogFormat connection` or `ErrorLogFormat request`, which would add extra lines per connection/request.
- **Error code and message** (`%E: %M`) unchanged, so `AHxxxxx: ...` and `PHP Warning: ...` read the same.
- **Lines still start with `[`:** `check_image` (`scripts/build_docker_image.sh`) relies on it to separate error-log lines from access-log lines.
- **Overrides:** an `ErrorLogFormat` in a `tent.d/*.conf` drop-in loads later at server scope and wins; a per-`VirtualHost` `ErrorLogFormat` also wins. Document both.
- **Internal redirects, subrequests, `ErrorDocument`:** covered, since the field is absent from the format regardless of the header.
- **Outside the format's reach** (document, do not fix): lines Apache writes before its configuration is parsed (no request context, so nothing to leak), and a PHP `error_log=/path` ini setting, which makes PHP write the file directly, bypassing Apache's format.

## Solution

Ship a default `ErrorLogFormat` that omits the `Referer`. Keep every other stock field (time, module and level, pid, client, error code, message) so the line stays useful for diagnosis.

- Install it from a new `conf-enabled` file, `00-tent-error-log.conf`, loaded **before** `zz-tent-1-overrides.conf`, so a `/etc/apache2/tent.d/*.conf` drop-in can still override it (see Configuration files).
- Expose an escape hatch that mirrors `TENT_ACCESS_LOG_FORMAT`: `TENT_ERROR_LOG_FORMAT=safe|stock` (see Escape hatch).
- Update `docs/guides/tent/reference.md`: remove the error-log `Referer` item from "What can still be logged", and document the new format and how to override it.

### Escape hatch

`TENT_ERROR_LOG_FORMAT`, validated in `envvars-tent.sh` exactly like `TENT_ACCESS_LOG_FORMAT`:

| Value | Effect |
|---|---|
| `safe` (default, also when unset or empty) | Tent's `ErrorLogFormat`: the stock fields without the `Referer` |
| `stock` | Tent sets no `ErrorLogFormat`, so Apache uses its compiled-in format, `referer:` suffix included |
| anything else | Apache refuses to start: `TENT_ERROR_LOG_FORMAT: invalid preset '<v>' (accepted: safe, stock)` |

Mechanism: `Define tent_error_log_${TENT_ERROR_LOG_FORMAT}` and Tent's `ErrorLogFormat` inside `<IfDefine !tent_error_log_stock>`, as the access-log conf does. `stock` is the only way to get the *true* compiled-in format back: `ErrorLogFormat` cannot be unset, so a drop-in can only approximate it.

- Named `stock` rather than `default` (the original suggestion), since `safe` is the default. The access-log `combined` is Apache's own name for its format; the error log has none.
- Independent of `TENT_ACCESS_LOG_FORMAT`: each log is chosen on its own.
- Documented in `docs/guides/tent/reference.md` (with the warning that `stock` reintroduces the `Referer` leak), and the env var list in `README.md` next to `TENT_ACCESS_LOG_FORMAT`.
- A `tent.d/` drop-in setting `ErrorLogFormat` still wins over either value.

### Format string

Apache's stock error-log format is hard-coded (`log.c`, `do_errorlog_default`), not an `ErrorLogFormat` string. The Apache docs give an *approximate* equivalent:

```apache
ErrorLogFormat "[%{u}t] [%-m:%l] [pid %P:tid %T] %7F: %E: [client\ %a] %M% ,\ referer\ %{Referer}i"
```

Non-normative starting point for Tent's `safe` format:

```apache
ErrorLogFormat "[%{u}t] [%-m:%l] [pid %P] %7F: %E: [client\ %a] %M"
```

**The spec is the stock-differential test** (see Testing strategy): the final string is whatever makes the `safe` lines match the `stock` lines byte for byte once the referer suffix is stripped. Fixed regardless:

- **`[pid %P]`, no `:tid`.** The image runs `mpm_prefork` (required by `mod_php`), and stock prints `:tid` only under threaded MPMs.
- **No `%{Referer}i`.**
- **Only the default (unnamed) format.** No `ErrorLogFormat connection` or `ErrorLogFormat request`.

Points to verify while implementing:

- **Empty fields.** `%E: ` (APR status, non-zero only) and `%7F: ` (source file, `LogLevel debug` only) must vanish cleanly when empty; this may need `% ` delimiters or `%-` modifiers.
- **No client.** `[client\ %a]` must disappear entirely on lines with no client.
- **`[remote ...]`.** Stock also prints a `[remote ip:port]` field when `mod_remoteip` changes the client address. That module is not enabled in the image; the differential test would catch it if it ever is.

### Configuration files

- **New `dockerfiles/tent/apache/00-tent-error-log.conf`**, mirroring `00-tent-access-log.conf` (one concern per file): `Define tent_error_log_${TENT_ERROR_LOG_FORMAT}` and the `ErrorLogFormat` inside `<IfDefine !tent_error_log_stock>`. In C-locale order it sorts after `00-tent-0-php-log-level.conf` and `00-tent-access-log.conf` and before `zz-tent-1-overrides.conf`, so `tent.d/` drop-ins still win; `check_error_log` asserts the order.
- **`dockerfiles/tent/Dockerfile`:** one more `COPY --from=tent-assets apache/00-tent-error-log.conf /etc/apache2/conf-enabled/00-tent-error-log.conf` next to the access-log one. The existing build-time `apache2ctl -t` sources `envvars`, so it validates the file with the default `safe`.
- **`dockerfiles/tent/apache/envvars-tent.sh`:** a second `case` block validating `TENT_ERROR_LOG_FORMAT` (`""|safe` → `safe`, `stock`, otherwise the `invalid preset` error and `exit 1`), alongside the access-log one.
- **Scope:** only the published `darthjee/tent` image. Like `TENT_ACCESS_LOG_FORMAT`, it has no effect on `dev_tent` or `tent-test`; the reference docs and `README.md` say so.

### Alternatives considered

The `referer:` suffix is added by Apache itself when it writes the line, from the request's `Referer` header, not by PHP or Tent. Chosen: **a default `ErrorLogFormat` without `referer`**, the only option that covers every line source with no side effect on proxying. Note that `ErrorLogFormat` replaces Apache's compiled-in format entirely, so Tent owns a format string that reproduces the stock fields.

Rejected:

- **Scrubbing in Tent's `Logger`:** the `Logger` never writes the Referer, and PHP and Apache lines would be untouched.
- **`RequestHeader unset Referer early` (mod_headers):** removes it from the error log, but Tent would also stop forwarding `Referer` upstream, breaking backends that rely on it (analytics, CSRF/origin checks).
- **Filtering stderr (e.g. `sed` in the entrypoint):** fragile, adds a process and buffering, and a `tent.d/` drop-in cannot opt out.
- **Documenting the `tent.d/` drop-in only:** leaves consumers unsafe by default, the situation #314 set out to end.

### Backward compatibility

- **Target release: 1.5.0** (minor), like #314's access-log defaults in 1.4.0: it changes a default, visible behaviour of the image. Docs say "from 1.5.0".
- **stderr consumers parsing `, referer: ...`** lose it; that is the intended change. The documented way back is `TENT_ERROR_LOG_FORMAT=stock`; a `tent.d/` drop-in can also set any `ErrorLogFormat`.
- **Existing overrides keep working:** an `ErrorLogFormat` in a `tent.d/` drop-in or a `VirtualHost` still wins. Caveat to document: a consumer's own `conf-enabled/*.conf` that sorts *before* Tent's file would be silently overridden (the last server-scope `ErrorLogFormat` wins), so `tent.d/` is the supported override point.
- **Docs to update** in `docs/guides/tent/reference.md`: the error-log item in "What can still be logged" (~line 120), the Referer mention in "Restrict access to the logs" (~line 395), and a new subsection describing the default format and how to override it. The existing sample error-log lines (~lines 218 and 283) have no `referer:` suffix and stay as they are. `README.md` lists the new `TENT_ERROR_LOG_FORMAT` next to `TENT_ACCESS_LOG_FORMAT`.

### Testing strategy

Image-only change (no PHP code): verified in `check_image` (`scripts/build_docker_image.sh`) by a new `check_error_log`, modelled on `check_access_log`. No PHPUnit or end-to-end harness changes. Each case sends `GET /probe?token=SMOKE` with `Referer: http://x/?ref=LEAK` and inspects the error-log (`[`-prefixed) lines. All cases run as the image's default user (`app`).

| Case | Setup | Asserts |
|---|---|---|
| safe (default) | nothing mounted, default `LOG_LEVEL=debug` | Tent's `[DEBUG] [404] - no rules matched ...` line is present; no `[`-line contains `LEAK` or `x/?ref`; the line keeps `[php:notice]`, `[pid N]` and `[client ...]` and ends with the message |
| PHP notice | a mounted `configure.php` raising `trigger_error(..., E_USER_WARNING)` (as in `check_php_diagnostics`) | the `[php:warn]` line contains no `LEAK` |
| drop-in | `tent.d/zz-test.conf` with `ErrorLogFormat "DROPIN %M"` | Tent's line starts with `DROPIN ` |
| stock (differential) | `TENT_ERROR_LOG_FORMAT=stock`, so Apache uses its compiled-in format | the request lines carry `, referer: http://x/?ref=LEAK` (proves the stock path really skips Tent's format); after normalising timestamps, pids, client ports and stripping that suffix, the request lines (Tent `Logger`, PHP warning) and the AH00163 startup line are identical to the safe case's. Enforces the byte-for-byte rule and catches base-image drift |
| empty value | `TENT_ERROR_LOG_FORMAT=` | same as safe |
| invalid value | `TENT_ERROR_LOG_FORMAT=bogus` | Apache refuses to start with the accepted values listed, as with `TENT_ACCESS_LOG_FORMAT` |
| conf order | none | the new conf sorts before `zz-tent-1-overrides.conf` in `conf-enabled` (C locale), as the PHP log-level check does |

The existing `check_access_log` cases must keep passing: they separate the two logs by the leading `[`.

### Performance & security

**Performance:** nothing measurable. Apache formats every error-log line either way and the new format drops a field; the only cost is one more `conf-enabled` file read at startup.

**Security:** the docs in `docs/guides/tent/reference.md` must stay accurate about what remains:

1. **"What can still be logged":** replace the error-log item with: the default format (from 1.5.0) omits the `Referer`. Still logged: the client address; request data inside Apache's own messages (e.g. `AH00126: Invalid URI in request GET /x?token=...` for a malformed request, query string included); and the PHP diagnostics (error messages, stack-trace argument values). Restoring Apache's stock format (`TENT_ERROR_LOG_FORMAT=stock`, or a drop-in) brings the `Referer`, query string included, back.
2. **"What can still be logged":** add one line: Tent still forwards the `Referer` header upstream (deliberately, see Alternatives considered), so the upstream's own logs may record it. That is outside Tent's control.
3. **"Restrict access to the logs":** drop "the `Referer` header (query string included)" from the list, add "the request line of malformed requests Apache rejects (query string included)", and point to (1) for setups that restore the stock format.
4. **Override docs:** wherever the docs describe restoring the stock format, warn in one line that it reintroduces the `Referer` leak.

## Benefits

- Consumers relying on Tent defaults (e.g. Kerghan's standalone distribution) no longer leak OAuth `code`/`state`, reset tokens or other `Referer` query values to `docker logs`, completing what #314 started for the access log.
- One switch per log (`TENT_ACCESS_LOG_FORMAT`, `TENT_ERROR_LOG_FORMAT`) with the same `safe`-by-default contract, and an exact way back to Apache's stock behaviour.
- The differential check pins the format to stock Apache, so a base-image update that changes the stock format fails the build instead of silently drifting.
