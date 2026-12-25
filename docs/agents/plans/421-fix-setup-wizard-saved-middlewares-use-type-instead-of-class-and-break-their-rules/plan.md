# Plan: Fix setup wizard: saved middlewares use `type` instead of `class` and break their rules

Issue: [421-fix-setup-wizard-saved-middlewares-use-type-instead-of-class-and-break-their-rules.md](../../issues/421-fix-setup-wizard-saved-middlewares-use-type-instead-of-class-and-break-their-rules.md)

## Overview
The wizard will write middlewares with `class` and omit blank optional fields. The backend does not change. A fixture kept on both sides proves that the wizard's output builds in the backend, and a CI job keeps the two copies identical.

## Agents involved

- [frontend](frontend.md)
- [tent](tent.md)
- [infra](infra.md)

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
