# Orchestrator `harness/run.sh`

Write the host-side orchestrator that brings the matrix up, drives every request through `harness_client`, asserts, and always tears down. The issue's *Execution model*, *Request set*, *Header comparison rule* and *Assertions* sections are the specification. This step only fixes the shape.

**Setup**

- `#!/usr/bin/env bash`, `set -euo pipefail`, mode `0755`. `cd "$(dirname "${BASH_SOURCE[0]}")/.."` to run from the repo root.
- Fail fast, with a message pointing to `make harness` / `make ci-harness`, when `TENT_HARNESS_VERSION` or `TENT_HARNESS_ARCH` is unset.
- Run `docker image inspect "darthjee/tent:${TENT_HARNESS_VERSION}-verify-${TENT_HARNESS_ARCH}"`. On failure, exit non-zero with "run `make ci-verify-tent` first". Never pull.
- Set `COMPOSE=(docker compose -p "tent-harness-$$" --profile harness)`, plus a temp dir from `mktemp -d`.
- Install a `trap` on `EXIT INT TERM`: dump the collected failure evidence (if any), then `"${COMPOSE[@]}" down -v --remove-orphans`, then remove the temp dir. Evidence is collected **before** `down`.
- `READY_TIMEOUT=${TENT_HARNESS_READY_TIMEOUT:-60}`.

**HTTP helper**

- One function, e.g. `fetch <url> <out_prefix>`, running `"${COMPOSE[@]}" run --rm --no-deps -T harness_client curl -sS -i <url>`. `--no-deps` stops `run` from re-starting the linked services. Pass `curl` explicitly after the service name (`… harness_client curl -sS -i <url>`), so the call does not depend on how the pinned image's entrypoint treats a leading option. Do not pass `--compressed`.
- Split the output on the first blank line (`\r\n\r\n`) into `<out_prefix>.headers` and `<out_prefix>.body`, byte-exact (e.g. with `awk` in binary-safe mode, or `perl -0777`). `-i` keeps curl's own errors on stderr apart from the headers.
- Header normalisation for the comparison rule: lower-case names, keep **every** line, keep the order within a name, drop the ignore list (`date`, `server`, `connection`, `keep-alive`, `transfer-encoding`, `x-powered-by`), strip `\r`. Compare the status code separately.

**Readiness** (no `sleep N` waits; a short poll interval inside a bounded loop is fine)

- `harness_httpbin`: `http://httpbin/status/204` must answer 204.
- `tent_harness`, `tent_harness_log`, `tent_harness_dev_guard`: `/status/204` must answer 204.
- `tent_harness_off`: `/status/204` must answer 200 with a body starting with `tent smoke echo` (the warning goes to stderr).
- `tent_harness_dev_off`: `/status/204` must answer 200 with a body containing `tent smoke warning` (with `display_errors` on, the warning is printed first, so the body does not start with the echo).
- On timeout, print "harness configuration not loaded or service not ready: <service>" plus that container's full log, and exit non-zero. Never report a timeout as a body mismatch.

**Assertions**

- For each path in `/json`, `/html`, `/robots.txt`, `/status/404` and `/response-headers?Set-Cookie=a%3D1&Set-Cookie=b%3D2`, fetch the upstream reference once from `http://httpbin<path>`, then run the per-service checks from the issue's *Assertions*, items 3–8.
- Stderr only: `docker logs "$("${COMPOSE[@]}" ps -q <service>)" 2>&1 >/dev/null`. Stdout only: `docker logs … 2>/dev/null`.
- Counts are taken immediately before and after each request: `tent smoke warning` lines +1 on the production services; on `tent_harness_log`, also exactly one new `[WARN] OutputGuard discarded 16 bytes of stray output before the response was sent` and exactly one new `[DEBUG] OutputGuard stray output excerpt: tent smoke echo\n` (a literal backslash-n). Match these with `grep -F`.
- `tent_harness`: zero `OutputGuard` lines on stderr.
- Print one `PASS <service> <path> <check>` line per check, so the CI log reads as a checklist.

**Failure**

- On the first failed check, record the service, path, expected vs actual (a `diff` of headers, `cmp -l | head` of bodies), the received body and headers, and that container's full stderr. Exit non-zero; the trap prints it all and tears down.
- Messages for the dev services must say they prove the ini divergence and the guard's independence from it, not the contents of a dev image.

## Files to Change

- `harness/run.sh`: new, executable; the orchestrator and all assertions.
