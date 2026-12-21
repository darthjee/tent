# Reference

Quick-reference material for the `darthjee/tent` image, split by topic.

- [Overview](reference/overview.md) — tables for container paths, handlers, middlewares, cache matchers and rule matchers.
- [Access log](reference/access-log.md) — `TENT_ACCESS_LOG_FORMAT`, the safe format, `/etc/apache2/tent.d/` drop-in overrides and what can still be logged.
- [Error log](reference/error-log.md) — `TENT_ERROR_LOG_FORMAT`, the safe error format and error-log drop-in overrides.
- [Server identity](reference/server-identity.md) — the `Server`, `ServerSignature` and `X-Powered-By` defaults, how to restore the version details, and upstream headers.
- [Stray output](reference/stray-output.md) — the `TENT_OUTPUT_GUARD` modes, the log lines they write, headers already sent, failed requests and what the guard does not cover.
- [PHP error output](reference/php-error-output.md) — where diagnostics go, how to override the defaults, log access and rotation, source-tarball deployments and the upgrade note.

[← Back to How to Use darthjee/tent](README.md)
