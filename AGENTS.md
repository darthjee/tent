# AGENTS.md

Shared guidance for AI agents (Claude Code, GitHub Copilot, etc.) working in this repository.

## What Is Tent

Tent is a PHP-based intelligent reverse proxy server that routes HTTP requests to backend services, caches responses, or serves static files based on configuration rules. It runs on Apache with PHP inside Docker containers.

## Documentation

Agent-specific documentation lives under [`docs/agents/`](docs/agents/). Developer-facing guides live under [`docs/`](docs/).

### Agent docs (`docs/agents/`)

| File | Contents |
|------|----------|
| [Folder Structure](docs/agents/folder-structure.md) | Top-level directory layout and the role of each folder. |
| [Architecture](docs/agents/architecture.md) | Source layout, key components, configuration patterns, class loading, dev API/frontend, testing conventions. |
| [Runtime Flow](docs/agents/flow.md) | Entry point, request lifecycle, execution path from Apache to response. |
| [Dev Application](docs/agents/dev-app.md) | Sample app used to test Tent: backend (PHP/MySQL), frontend (React/Vite), tests, CI jobs, and Docker Compose layout. |
| [Contributing](docs/agents/contributing.md) | Commit guidelines, PR standards, code organization, and refactoring rules. |
| [Releasing](docs/agents/releasing.md) | Release runbook: `scripts/release.sh` usage, exit codes, resuming, and the manual release. |
| [Plans](docs/agents/plans/) | Implementation plans for ongoing or upcoming work. |
| [Issues](docs/agents/issues/) | Detailed specs for open GitHub issues. |
| [Specs](docs/agents/specs.md) | Index of every spec in `docs/agents/specs/`: forward-looking designs that guide future work, not yet implemented. |

### Developer docs (`docs/`)

| File | Contents |
|------|----------|
| [Request Handlers](docs/request-handlers.md) | Differences between `default_proxy`, `proxy`, and `static`, including options and examples. |
| [Creating Middlewares](docs/creating-middlewares.md) | How to build custom middlewares; interface, short-circuiting, built-in middlewares. |
| [FileCacheMiddleware Matchers](docs/file-cache-middleware-matchers.md) | Matcher configuration for `FileCacheMiddleware`; migration from deprecated `httpCodes`. |
| [Adding Request Matchers](docs/adding-request-matchers.md) | How to add new `RequestMatcher` classes. |

### Issues (`docs/agents/issues/`)

Each file documents a GitHub issue. Naming convention:

    docs/agents/issues/<github_issue_id>_<issue_name>.md

Example: `docs/agents/issues/42_add-negative-matcher.md` for issue #42.

### Plans (`docs/agents/plans/`)

Each plan is a directory named after the GitHub issue ID and topic:

    docs/agents/plans/<github_issue_id>_<topic>/plan.md

Example: `docs/agents/plans/42_add-negative-matcher/plan.md` for issue #42.

### Specs (`docs/agents/specs/`)

Forward-looking designs that guide future work but are not implemented yet. Unlike issues and plans, a spec is not tied to one issue: it records the agreed direction, prerequisites, and open points for a later change. Naming convention (kebab-case topic):

```text
docs/agents/specs/<topic>.md
```

Example: `docs/agents/specs/user-authentication.md`.

A large spec may be split into an index file plus parts, in a folder named after the topic:

```text
docs/agents/specs/<topic>.md          # index: status, goal, decisions, links to each part
docs/agents/specs/<topic>/<part>.md   # one file per part
```

Every spec is listed in [`docs/agents/specs.md`](docs/agents/specs.md), the permanent specs index. Add an entry there when you create a spec, and remove it when the spec is removed.

## Engineering Standards

- **PHP**: PSR-12 code style, enforced via `composer lint` / `composer lint:fix`.
- **JavaScript/React**: ESLint, enforced via `npm run lint` / `npm run lint_fix`.
- **PHP tests**: PHPUnit — unit and integration tests under `source/tests/`.
- **Frontend tests**: Jasmine — specs under `dev/frontend/spec/` and `frontend/spec/`.
- **PHP dependencies**: Composer.
- **JS dependencies**: npm.
- **Atomic commits**: one logical change per commit. Tests and implementation go in the same commit; documentation updates (issue files, plan files) are separate commits.
- **Small PRs**: one PR per GitHub issue. For large features, break into sub-issues and open one PR per sub-issue.

## Commands

**Always use Docker Compose (v2 syntax). Never run commands directly on the host.**

The one exception is `scripts/release.sh`, which runs on the host, as it needs the maintainer's `git` and `gh` credentials. See [Releasing](docs/agents/releasing.md).

Use `docker compose run` for one-off commands and `docker compose exec` only when the service is already running via `docker compose up`.

`make` targets and `.claude/scripts/check_*.sh` already isolate each checkout's containers from any other Tent checkout/worktree on the same host, automatically, via `scripts/compose_project_name.sh` (no hardcoded `container_name`, and `COMPOSE_PROJECT_NAME` derived from the checkout's absolute path rather than its directory basename). If you type a bare `docker compose ...` command directly instead of going through those entry points, run this once per shell session first to get the same isolation:

```bash
export COMPOSE_PROJECT_NAME="$(./scripts/compose_project_name.sh)"
```

### Backend (PHP)
```bash
docker compose run --rm tent_tests composer tests              # All tests
docker compose run --rm tent_tests composer tests:unit        # Unit tests only
docker compose run --rm tent_tests composer tests:integration # Integration tests
docker compose run --rm tent_tests vendor/bin/phpunit tests/unit/path/to/TestFile.php  # Single test file
docker compose run --rm tent_tests composer lint              # Check code style
docker compose run --rm tent_tests composer lint:fix          # Auto-fix code style
docker compose run --rm tent_tests composer docs              # Generate PHPDoc
docker compose run --rm tent_tests composer complexity        # PHPMD analysis
```

### Frontend (React/Vite)
```bash
docker compose run --rm frontend_dev npm test          # Jasmine tests
docker compose run --rm frontend_dev npm run lint      # ESLint
docker compose run --rm frontend_dev npm run lint_fix  # Auto-fix
docker compose run --rm frontend_dev npm run build     # Build static files for production
```

### Setup wizard (`frontend/`)
```bash
docker compose run --rm frontend_setup_build sh -c "npm ci && npm test"          # Jasmine tests
docker compose run --rm frontend_setup_build sh -c "npm ci && npm run lint"      # ESLint
docker compose run --rm frontend_setup_build sh -c "npm ci && npm run lint_fix"  # Auto-fix
docker compose run --rm frontend_setup_build sh -c "npm ci && npm run build"     # Build into frontend/dist/
```

### Dev API
```bash
docker compose run --rm api_dev composer tests
docker compose run --rm api_dev php bin/migrate_databases.php  # Run DB migrations
```

### Release scripts
```bash
docker compose run --rm scripts_tests   # Shell tests of the release scripts
```

### End-to-end harness (production image)
```bash
make harness ARCH=<host arch>   # Build the verify tag (amd64 or arm64) and run the harness
make ci-harness ARCH=<arch>     # Run against an existing verify tag
```
See [End-to-end harness](docs/agents/dev-app/end-to-end-harness.md). `harness/` is owned by the `harness` agent.

### Startup
```bash
make build && docker compose up   # Full setup
make dev                          # Interactive test shell
```

## Services

These ports are published only through `docker-compose.ports.yml`, opted into by `make dev-up`/`make dev-api`; a bare `docker compose up`/`run` on `docker-compose.yml` alone binds no host ports. Each port is overridable via an env var (default shown below), so a second checkout can run `make dev-up`/`make dev-api` concurrently on different host ports (e.g. `TENT_APP_PORT=8081 make dev-up`).

| Service | Port | Override variable | Purpose |
|---------|------|--------------------|---------|
| `tent_app` | 8080 | `TENT_APP_PORT` | Main Tent proxy |
| `api_dev` | 8040 | `API_DEV_PORT` | Mock backend API |
| `frontend_dev` | 8030 | `FRONTEND_DEV_PORT` | Vite dev server |
| `api_dev_phpmyadmin` | 8050 | `API_DEV_PHPMYADMIN_PORT` | DB management UI |
| `tent_httpbin` | 3060 | `TENT_HTTPBIN_PORT` | HTTPBin for testing |

## Language

All code, comments, and documentation must be in **English**.
