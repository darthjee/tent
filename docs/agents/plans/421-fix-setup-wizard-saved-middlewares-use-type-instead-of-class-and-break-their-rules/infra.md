# infra Plan: Fix setup wizard middleware shape

Main plan: [plan.md](plan.md)

## Shared contracts

- **Middleware shape** written by the wizard: `{"class": "Tent\\Middlewares\\<Name>", <fields>}`. No `type` key. Optional fields left blank are absent.
- **Fixture**: `frontend/spec/fixtures/wizard_rules.json` (owned by `frontend`) and `source/tests/fixtures/setup/wizard_rules.json` (owned by `tent`) are byte-identical: 2-space indentation, trailing newline. The CI job owned by `infra` diffs exactly these two paths.
- **Fixture content**: `{"rules": [...]}` with one rule per middleware, in this order. Each rule is `{"handler": {"type": "proxy", "host": "http://api:80"}, "matchers": [{"method": "GET", "uri": "/<uri>", "type": "exact"}], "middlewares": [<one middleware>]}`.

| `<uri>` | `<Name>` | fields, in this order |
| --- | --- | --- |
| `file-cache` | `FileCacheMiddleware` | `"location": "./cache"` |
| `cache-staleness` | `CacheStalenessMiddleware` | `"location": "./cache"`, `"host": "http://api:80"`, `"maxAgeSeconds": 60` |
| `cache-cleanup` | `CacheCleanupMiddleware` | `"location": "./cache"` (no `clear`) |
| `set-headers` | `SetHeadersMiddleware` | `"headers": {"Host": "backend.local"}` |
| `rename-header` | `RenameHeaderMiddleware` | `"from": "Host"`, `"to": "X-Forwarded-Host"` |
| `set-path` | `SetPathMiddleware` | `"path": "/index.html"` |
| `filter-query` | `FilterQueryParamsMiddleware` | `"params": ["page", "limit"]`, `"mode": "allow"` |
| `redirect` | `RedirectMiddleware` | `"pattern": "#^/old/(.*)$#"`, `"replacement": "/new/$1"` |

## Implementation Steps

### Step 1 — CI job comparing the fixtures
In `.circleci/config.yml`, add a `wizard_fixture_check` job (a light executor, `checkout` without `prepare_source`/`prepare_dev_folder`, since both folders are needed) running `diff source/tests/fixtures/setup/wizard_rules.json frontend/spec/fixtures/wizard_rules.json`. Add it to the workflow with `filters: *all_tags`, to the `all_checks` anchor, and to the two inline `requires` lists of the `release-digest-tent-test-*` jobs, so releases require it.

## Files to Change
- `.circleci/config.yml` — new job and release requirements

## CI Checks
- Run the same `diff` command locally once both fixtures exist.
