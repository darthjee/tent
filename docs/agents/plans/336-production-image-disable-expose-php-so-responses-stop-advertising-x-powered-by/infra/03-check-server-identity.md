# Check the server identity over HTTP

In `scripts/build_docker_image.sh`, following the shape of the access-log check (`CHECK_ACCESS_LOG_SH`, `run_access_log_case`, `check_access_log`):

1. Add `CHECK_SERVER_IDENTITY_SH`, a heredoc script with a comment describing the contract. It must:
   - run without `set -e` and report every failure together;
   - `trap ':' TERM` before starting `apache2-foreground` in the background;
   - poll `http://localhost/` until it answers with any status (no `curl -f`: it answers `404`), giving up if Apache exits;
   - fetch each path with `curl -D <headers> -o <body>` and strip CR from the headers;
   - print the Apache output when it fails.
2. It takes `EXPECT=default|override` and rejects any other value. Assertions:

   | Request | `default` | `override` |
   | --- | --- | --- |
   | `/probe` (`404` from Tent) | status `404`; a line exactly `Server: Apache`; no `X-Powered-By` (case-insensitive) | status `404`; a line exactly `Server: Apache/2`; no `X-Powered-By` |
   | `/%2f` (`404` from Apache) | same header assertions; body contains `was not found on this server`; body has neither `<address>` nor `Apache/` | same header assertions; body contains `was not found on this server` and `<address>Apache/2 ` |

3. Add `run_server_identity_case <ref> [docker run options...]`: `docker run --rm --platform "$PLATFORM"` with `--entrypoint bash` and no `--user`.
4. Add `check_server_identity <ref>`, with a subshell body so its `EXIT` trap stays local. It creates a temp dir holding `tent.d/zz-test.conf` with `ServerTokens Major` and `ServerSignature On` (directories `755`, file `644`), then runs the `default` case with nothing mounted and the `override` case with `-v "${dir}/tent.d:/etc/apache2/tent.d:ro"`.
5. Call it from `check_image` when `CHECK_SERVER_IDENTITY` is non-empty.

The core of a prototype which behaved as expected (`fail` collects a message):

```bash
request() {
  curl -s --max-time 10 -D /tmp/headers -o /tmp/body "http://localhost$1" || fail "request failed: $1"
  headers="$(tr -d '\r' < /tmp/headers)"
  body="$(cat /tmp/body)"
}

for path in /probe /%2f; do
  request "$path"
  grep -q '^HTTP/1.1 404 ' <<<"$headers" || fail "$path: expected status 404"
  grep -qxF "$server" <<<"$headers" || fail "$path: expected '$server'"
  ! grep -qi '^x-powered-by:' <<<"$headers" || fail "$path: response carries X-Powered-By"
done
# $body now holds the /%2f error page.
```

## Files to Change
- `scripts/build_docker_image.sh` — new check script, its two helper functions and the call in `check_image`.
