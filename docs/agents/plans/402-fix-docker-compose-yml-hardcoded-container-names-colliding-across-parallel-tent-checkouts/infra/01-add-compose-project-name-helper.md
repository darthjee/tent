# Add a per-checkout COMPOSE_PROJECT_NAME helper and drop hardcoded container names

Add a small committed helper that prints a `COMPOSE_PROJECT_NAME` unique to the checkout it runs from, derived from the checkout's absolute path (not its directory basename, which two sibling checkouts/worktrees can share). Then drop the 8 hardcoded `container_name` entries from `docker-compose.yml` so Compose falls back to `<project>_<service>_<n>` naming, now driven by that unique project name once step 02 wires it in.

The helper should be a short, dependency-free shell script, e.g.:

```bash
#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
echo "tent_$(printf '%s' "$root" | shasum -a 1 | cut -c1-10)"
```

It must be deterministic for a given checkout path (same checkout → same name every run, so Compose can find/reuse its own containers across repeated invocations) and different for any two distinct absolute paths, regardless of their basenames.

## Files to Change

- `scripts/compose_project_name.sh` — new helper script; prints the computed `COMPOSE_PROJECT_NAME` for the checkout it's run from (resolved relative to its own location, not the caller's cwd).
- `docker-compose.yml` — remove the `container_name:` line from `api_dev_mysql`, `base_build` (`tent_build`), `tent_tests`, `tent_app`, `api_dev`, `frontend_dev`, `api_dev_phpmyadmin`, `tent_httpbin`. Leave everything else (images, volumes, `links`, `depends_on`, `environment`) unchanged — the existing `links:` aliases (e.g. `tent_app:tent_app`, `api_dev_mysql:mysql`) already reference services by *service* name, not by `container_name`, so they keep working once Compose names containers itself.
