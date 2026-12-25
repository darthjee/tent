# frontend Plan: Fix setup wizard middleware shape

Main plan: [plan.md](plan.md)

The work is in `frontend/` (the setup wizard), not in `dev/frontend/`.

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

### Step 1 — Emit `class`, omit blank optional fields, adapt the readers
In `ruleBuilder.js`, add the namespace prefix `Tent\Middlewares\` and a helper that returns the short name of a built middleware (it strips only that prefix, so any other class is returned unchanged). `buildMiddleware` emits `{class, ...fields}`. It omits a field with `required: false` when it is blank: raw value missing or whitespace, or a converted list that is empty. Required fields keep today's behaviour. `middlewareToFormValues` and `analyzeRules.js` use the helper; the form state stays `{type, values}` and `RuleForm.jsx` needs no change. Warning messages show the short name, and an unknown class is still reported.

### Step 2 — Specs and fixture
Add the fixture. Add `spec/components/ruleBuilder_spec.js`: build each rule with `buildRule` from raw form values (strings, with `clear` blank) and compare the whole result with the fixture, read with `readFileSync(new URL('../fixtures/wizard_rules.json', import.meta.url))`; assert that the fixture's middlewares cover every entry of `MIDDLEWARE_TYPES`; cover blank and filled optional lists (including `", ,"`) and the round-trip through `middlewareToFormValues`. Move the middleware objects in `analyzeRules_spec.js` to `class`.

## Files to Change
- `frontend/assets/js/components/ruleBuilder.js` — emit `class`, omit blank optional fields, short-name helper
- `frontend/assets/js/lib/analyzeRules.js` — read the short name from `class`
- `frontend/spec/components/ruleBuilder_spec.js` — new specs
- `frontend/spec/lib/analyzeRules_spec.js` — new shape
- `frontend/spec/fixtures/wizard_rules.json` — new fixture

## CI Checks
- `frontend`: `docker compose run --rm frontend_setup_build sh -c "npm ci && npm run coverage"` (CI job: `frontend_test`)
- `frontend`: `docker compose run --rm frontend_setup_build sh -c "npm ci && npm run lint"` (CI job: `frontend_checks`)
