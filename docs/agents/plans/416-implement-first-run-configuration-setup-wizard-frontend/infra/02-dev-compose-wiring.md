# Dev Compose wiring

Give local dev the same `frontend/dist/` → `source/source/static/setup/` pairing the production image gets, so `tent_app` can serve the wizard locally while unconfigured.

- In `docker-compose.yml`'s `base` anchor (shared by `tent_tests`/`tent_app`/`api_dev`), add a volume mount alongside the existing `./dev/frontend/dist/:/home/app/app/source/static/` line:
  ```yaml
  - ./frontend/dist/:/home/app/app/source/static/setup/
  ```
- Add a one-off build service for the wizard, mirroring `base_build`'s role for the PHP image (a `command: echo done`-style job whose only purpose is to run once and produce output on the host), but for `frontend/`: reuse the existing `darthjee/node:0.2.1` image (same one `frontend_dev` uses), mount `./frontend:/home/node/app` plus a dedicated `node_modules` volume (parallel to `./docker_volumes/node_modules:/home/node/app/node_modules`, used by `frontend_dev`), and run `npm run build`. Name it something like `frontend_setup_build`.
- Wire `tent_app`'s `depends_on` to include the new build service alongside `base_build`, `tent_httpbin`, `api_dev`, `frontend_dev`, so `docker compose up`/`make dev-up` always rebuilds the wizard bundle before Tent starts.
- Confirm `AGENTS.md`'s `make build && docker compose up` / `make dev` startup instructions still produce a working `frontend/dist/` without an extra manual step (the new build service should run as part of normal startup, not need a separate documented command).

## Files to Change

- `docker-compose.yml` — new volume mount on the `base` anchor, new `frontend_setup_build` service, updated `tent_app.depends_on`.
