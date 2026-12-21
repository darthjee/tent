# Dev Application

The `dev/` directory contains a sample full-stack application used to test Tent end-to-end. It exercises Tent's proxy capabilities against a real backend and frontend.

## Overview

```
dev/
  api/        ← PHP backend (Apache + MySQL)
  frontend/   ← React 19 + Vite frontend
```

Tent acts as the reverse proxy in front of both: requests to `/persons` (and related routes) are forwarded to `api_dev`, and the frontend is served either via the Vite dev server (`frontend_dev`) or from pre-built static files.

The details are split by topic.

- [Backend (`dev/api/`)](dev-app/backend.md) — the mock PHP API: entry point, routes, request lifecycle, database and migrations, and how to add an endpoint.
- [Frontend (`dev/frontend/`)](dev-app/frontend.md) — the React 19 + Vite SPA: stack, folder structure, and dev vs production mode.
- [Testing](dev-app/testing.md) — the dev application's own suites: PHPUnit for the backend and Jasmine for the frontend.
- [End-to-end harness (production image)](dev-app/end-to-end-harness.md) — `harness/`, which runs the production image as a black box: services, failure paths, partial responses, how to read a failure, header comparison and mutation checks.
- [CI (CircleCI)](dev-app/ci.md) — the dedicated dev application jobs and where the harness runs.
- [Docker Compose services](dev-app/docker-compose.md) — the services, their dependency chain and the environment variables in `.env`.
