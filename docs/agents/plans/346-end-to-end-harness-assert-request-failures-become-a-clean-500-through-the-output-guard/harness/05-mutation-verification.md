# Mutation verification

A harness that cannot fail proves nothing. Before finishing, run each of these with `COMPOSE_FILE=docker-compose.yml:/path/to/mutation.yml make ci-harness ARCH=<arch>`, using a temporary override file outside the repo, and confirm the run exits non-zero at the expected check:

| Mutation | Expected failure |
|---|---|
| `TENT_HARNESS_FAIL: ""` on `tent_harness` | `status 500` (got `404`) on the first trigger |
| `TENT_HARNESS_FAIL: ""` on `tent_harness_dev_guard` | same, on the dev image |
| `TENT_OUTPUT_GUARD: "off"` on `tent_harness_log` | body / header checks of the failure paths |
| `OutputGuard` or `ServerErrorResponder` variant mounted over the image's copy, printing `MARKER` into the body | `body is the server error fixture` / `no marker in body` |
| `TENT_HARNESS_FAIL: "exception,fatal"` on `tent_harness_off` | the gating check |
| image containing `SmokeOutputMiddleware.php` (for example a derived image with it copied into `/var/www/html/configuration/`) | `image no harness code` |

Also confirm the following:
- `make ci-harness VERSION=0.0.0` still fails with the "run `make ci-verify-tent` first" message, before pulling anything.
- A clean run passes every existing check plus the new ones.

Report the exact mutation files and the observed `FAIL` lines, so the architect can record them in the `docs/agents/dev-app.md` mutation table.

## Files to Change

- None committed. This step only verifies; the override files stay outside the repo.
