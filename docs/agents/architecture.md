# Architecture

How Tent is put together, split by topic.

- [Source Layout](architecture/source-layout.md) — the folder tree of `source/`, `dev/` and `docker_volumes/`.
- [Request Lifecycle](architecture/request-lifecycle.md) — the entry point's fixed order, `OutputGuard` and its failure handling, `ServerErrorResponder` and `ResponseSender`.
- [Routing](architecture/routing.md) — `Configuration`, `RequestProcessor`, `Rule`, the built-in handlers, middlewares and matchers, and the shape of a configuration rule.
- [First-Run Configuration](architecture/first-run-configuration.md) — the setup lock, `configuration.json`, the setup API and the setup wizard.
- [Content and Support Classes](architecture/content-and-support.md) — the cache and file abstractions, the HTTP client, utils, validators, exceptions and the manual class loader.
- [Logging](architecture/logging.md) — `Logger` and `LOG_LEVEL`, the debug log messages, the Apache access and error logs, PHP error output and server identity.
- [Dev Applications](architecture/dev-apps.md) — the mock dev API and the dev frontend.
- [Release Script](architecture/release-script.md) — the internals of `scripts/release.sh`: structure, flow, CI waiting, tests and release tag filter.

## Testing Conventions

- **PHP**: Use `Configuration::reset()` in `setUp()` to clear rules between tests. Test handler behavior via `Rule::match()` and handler execution separately.
- **Frontend**: Jasmine specs in `spec/`, mirroring source structure.
- **Integration tests**: Run against live containers; do not mock the database.

---

## Key Files

| File | Purpose |
|------|---------|
| `source/source/lib/service/RequestProcessor.php` | Core routing logic |
| `source/source/lib/Configuration.php` | Rule registry |
| `source/source/lib/request_handlers/RequestHandler.php` | Handler base with middleware application |
| `source/source/loader.php` | Manual class loading — update when adding classes |
| `docker_volumes/configuration/` | User-defined rules (not version-controlled) |
| `docs/` | Implementation guides for middlewares, matchers, handlers |
