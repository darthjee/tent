# Product-dev-extending Plan: Guard index.php against stray output before ResponseSender emits headers

Main plan: [plan.md](plan.md)

## Shared contracts

- `TENT_OUTPUT_GUARD` = `off` | `log` | `discard`, default `discard`. Unknown values behave as `discard` and write a `warn` line. The log lines and fatal-error behaviour are as given in [plan.md](plan.md#shared-contracts).
- The dev stack runs with `off`.

## Implementation Steps

### Step 1 — Consumer reference (`docs/guides/tent/reference.md`)

- Add a `## Stray output` (or `### TENT_OUTPUT_GUARD`) section covering:
  - what the guard does: any output printed before the response is sent is dropped, so the status, headers and body come from the `Response`;
  - the three modes and the default;
  - the `log` lines, with an example, and a warning that the `debug` excerpt may contain sensitive data (a `var_dump` of a request or of the configuration) and is removed by `LOG_LEVEL=info` or higher, while the byte-count line stays;
  - the unknown-value warning;
  - that it works with any `display_errors` value and in source-tarball deployments.
- In "PHP error output", qualify the fatal-error line: 500 with an empty body with `display_errors = Off`, 200 with an empty body with `display_errors = On` (link #340). Stray output before the fatal error no longer prevents the 500.
- In "Source-tarball deployments":
  - replace "A code-level protection which does not depend on these settings is planned in issue #335" with a link to the new section;
  - add how to pass `TENT_OUTPUT_GUARD` **and `LOG_LEVEL`** to PHP: `SetEnv` in the vhost or in the shipped `.htaccess` (needs `AllowOverride FileInfo`), `export` in `/etc/apache2/envvars`, PHP-FPM `env[TENT_OUTPUT_GUARD] = log` in the pool (`clear_env = yes` by default) or `SetEnv` with `proxy_fcgi`;
  - say that if the variable never arrives, the safe `discard` default applies.
- In "Upgrade note", add: stray output is now discarded by default; set `TENT_OUTPUT_GUARD=off` to restore the previous behaviour.

### Step 2 — Extension guides

Add a short "Output" note to `docs/creating-middlewares.md` (under "Best Practices") and to `docs/request-handlers.md` (a short section, linked from its table of contents):
- every byte must go through the `Response`;
- anything printed directly (`echo`, `var_dump`, warnings, a BOM in a configuration file) is discarded unless `TENT_OUTPUT_GUARD=off`;
- `TENT_OUTPUT_GUARD=log` helps find the culprit;
- calling `header()` directly or writing/streaming straight to the output is unsupported.

Link to the reference section. Update each file's table of contents where one exists.

## Files to Change

- `docs/guides/tent/reference.md` — new section, fatal-error line, tarball env propagation, upgrade note.
- `docs/creating-middlewares.md` — Output note under Best Practices.
- `docs/request-handlers.md` — Output section and TOC entry.

## Notes

- `docs/agents/architecture.md` is architect scope (see [plan.md](plan.md#notes)).
