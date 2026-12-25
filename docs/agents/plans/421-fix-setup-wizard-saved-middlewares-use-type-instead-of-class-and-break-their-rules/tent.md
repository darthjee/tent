# tent Plan: Fix setup wizard middleware shape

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

### Step 1 — Prove the wizard's output builds in the backend
Add the fixture and a PHPUnit test which loads it with `ConfigurationLoader::loadFromFile()`, then calls `handler()` on every registered rule (`Configuration::getRules()` also returns the trailing missing-request rule), which builds its middlewares. Also assert that `Middleware::build()` returns an instance of the declared `class` for each entry of the fixture, and that there are 8 rules. Reset `Configuration` in `setUp`/`tearDown`. No production code changes.

## Files to Change
- `source/tests/fixtures/setup/wizard_rules.json` — new fixture
- `source/tests/unit/lib/service/ConfigurationLoaderWizardRulesTest.php` — new test

## CI Checks
- `source`: `docker compose run --rm tent_tests composer tests:unit` (CI job: `unit_test`)
- `source`: `docker compose run --rm tent_tests composer lint` (CI job: `checks`)
