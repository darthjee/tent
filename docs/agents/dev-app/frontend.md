# Frontend (`dev/frontend/`)

A React 19 SPA built with Vite. It uses TanStack Query for data fetching and Bootstrap 5 for styling.

## Stack

| Tool | Purpose |
|------|---------|
| React 19 + Vite | Component rendering and build tooling |
| TanStack Query | Server state / data fetching |
| Bootstrap 5 | CSS framework |
| Sass | Extended CSS via `.scss` files |

## Structure

```
dev/frontend/
  assets/
    js/
      components/   ← React components (e.g. PersonList.jsx)
      clients/      ← Fetch wrappers (e.g. PersonClient.js)
    css/            ← Styles (.css / .scss)
  spec/             ← Jasmine tests
  index.html        ← App shell
  vite.config.js    ← Vite config
```

Entry point is `assets/js/main.jsx`, which mounts `<App>` inside a `QueryClientProvider`.

## Dev vs production mode

Controlled by `FRONTEND_DEV_MODE` in `.env`:

- `true` — Tent proxies requests to the Vite dev server (`frontend_dev:8080`). Hot Module Replacement works; changes reflect immediately without rebuilding.
- `false` — Tent serves the pre-built static files from `dev/frontend/dist/` (mounted into the Tent container at `source/static/`).

Build static files with:

```bash
docker compose run --rm frontend_dev npm run build
```
