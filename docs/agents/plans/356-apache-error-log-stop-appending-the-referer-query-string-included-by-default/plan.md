# Plan: Apache error log: stop appending the Referer (query string included) by default

Issue: [356-apache-error-log-stop-appending-the-referer-query-string-included-by-default.md](../../issues/356-apache-error-log-stop-appending-the-referer-query-string-included-by-default.md)

## Overview
Ship a default `ErrorLogFormat` in the published `darthjee/tent` image that reproduces Apache's stock error-log line minus the `, referer: <value>` suffix, selectable by a new `TENT_ERROR_LOG_FORMAT=safe|stock` variable (mirroring `TENT_ACCESS_LOG_FORMAT`), verified by a new `check_error_log` in `check_image` that compares the `safe` output against Apache's compiled-in format, and documented for consumers. Image, scripts and docs only — no PHP change.

See [infra.md](infra.md) for the full plan.
