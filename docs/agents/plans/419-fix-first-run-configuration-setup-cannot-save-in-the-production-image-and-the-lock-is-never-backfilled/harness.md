# harness Plan: Fix first-run configuration

Main plan: [plan.md](plan.md)

## Shared contracts

- Rely on: `configuration/` writable by `app` in the image; `POST /api/setup/configure` answers `200 {"configured": true}`; setup routes answer `404` once configured.

Spec: [First-run configuration flow for Tent](docs/agents/specs/first-run-configuration-flow-for-tent/specs.md)
Spec revision: `sha256:066c4f5d95e92ff1fda6a2a2171c1b72082b1b807f5537369b6a21ee3c4b86d7`
The spec wins on technical detail; the issue on scope.

## Implementation Steps

### Step 1 — Check first-run setup on the production image
Add a `tent_harness_setup` service to `docker-compose.yml` (production image, harness profile, **no** configuration mount), linked from `harness_client`. In `harness/run.sh`, check: `GET /api/setup/status` is `200 {"configured":false}`; `POST /api/setup/configure` with one proxy rule to `http://httpbin` returns `200`; `GET /json` is then proxied; `GET /api/setup/status` no longer reports unconfigured (the request now hits the proxy rule or `404`, so choose rule matchers that leave `/api/setup` unmatched and expect `404`). Add a POST helper next to `fetch()`. Start the service with the others, but give it its own readiness predicate, since `/status/204` is not proxied before setup.

Document the service in `docs/agents/dev-app/end-to-end-harness.md`.

Relies on: [backend-design.md](../../specs/first-run-configuration-flow-for-tent/backend-design.md#setup-api-endpoints)

## Files to Change
- `docker-compose.yml` — new harness service and link
- `harness/run.sh` — setup checks
- `docs/agents/dev-app/end-to-end-harness.md` — document them

## CI Checks
- `harness`: `make harness ARCH=<host arch>` (CI job: `verify-tent-linux`)

## Notes
- Use an exact or prefix matcher for `/json` only, so `/api/setup/status` answers `404` afterwards.
- The other harness services mount `harness/configuration`, so the backfill may write `.configured` there, or log a `debug` line per request when the mount is unwritable (Linux CI). Check the log assertions of `tent_harness_log` tolerate it.
