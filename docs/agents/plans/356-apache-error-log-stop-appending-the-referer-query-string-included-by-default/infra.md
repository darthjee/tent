# Infra Plan: Apache error log: stop appending the Referer (query string included) by default

Main plan: [plan.md](plan.md)

## Overview
Image-only change mirroring #314 (PR #317, commit `b4ede58`), which did the same for the access log: a new `conf-enabled` file selected by a validated env var, a `check_image` contract, and consumer/agent docs.

## Context
Apache's compiled-in error-log format appends `, referer: <value>` (query string included) to every line with a request context — Tent `Logger` output (`[php:notice]`), PHP diagnostics, Apache request-level messages. The issue fixes the acceptance rule: apart from that suffix, every line (request and startup lines alike) must be byte-for-byte what stock Apache prints. `TENT_ERROR_LOG_FORMAT=stock` must restore the true compiled-in format (Tent sets no `ErrorLogFormat`), and a `/etc/apache2/tent.d/*.conf` drop-in must still win. Target release: 1.5.0.

## Steps

- [01 — Error-log conf, env var validation and Dockerfile](infra/01-error-log-conf.md)
- [02 — check_error_log in check_image](infra/02-check-error-log.md)
- [03 — Documentation](infra/03-documentation.md)

## CI Checks
- `dockerfiles/tent`, `scripts/`: `make ci-verify-tent ARCH=<host arch>` — builds the image (its `apache2ctl -t` validates the conf) and runs `check_image`, including the new `check_error_log` (CI job: `verify-tent-linux` / `verify-tent-macos`).
- The `check-digest` release jobs run the same `check_image`, so the new check also guards releases.

## Notes
- The format string is not normative: step 01 starts from the candidate in the issue and iterates until step 02's differential case passes. Implement 01 and 02 together.
- Apache's `ErrorLogFormat` field-omission rules (`\ ` inside a field, `% ` delimiters, `%-` modifiers) decide whether `%7F: `, `%E: ` and `[client\ %a] ` vanish cleanly when empty; verify against real output, not the docs.
- Docs say "from **1.5.0**". The `README.md` "Next Release" line (currently 1.4.1) and the version bump belong to the release, not this change.
- `docs/guides/tent/reference.md` and `docs/agents/architecture.md` are documentation (architect's usual scope); they are kept in this plan because the content is tied to the image change, as #314 did.
