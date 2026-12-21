# Issue: Split docs/guides/tent/reference.md into hub + section files

## Description

Part of the docs-restructuring Epic #362: `docs/guides/tent/reference.md` is one of 7 files flagged as too large and due to be split into a hub + section files.

## Problem

`docs/guides/tent/reference.md` is 555 lines long — the largest file flagged in #362, well over the 300-line threshold. It covers 10 unrelated H2 topics in one file, making it hard to navigate and to link into precisely.

## Solution

Split the file following the hub-and-sections convention agreed in #362: `docs/guides/tent/reference.md` becomes a hub file (overview + links) at the same path, with its content broken into `docs/guides/tent/reference/<section>.md` files. This file is owned by the `product-dev-extending` agent.

### Scope boundaries

The current file has 10 H2 sections. Five are tiny (`Container paths` 13 lines, `Handlers` 8, `Middlewares` 12, `Cache matchers` 7, `Rule matchers` 9 — 49 lines combined) and five are substantial (`Access log` 72, `Error log` 50, `Server identity` 53, `Stray output` 145, `PHP error output` 184).

Section files (6 total), under `docs/guides/tent/reference/`:

- `overview.md` — the 5 small sections (`Container paths`, `Handlers`, `Middlewares`, `Cache matchers`, `Rule matchers`), combined.
- `access-log.md` — the `Access log` section (including its `TENT_ACCESS_LOG_FORMAT`, `Safe format`, `Drop-in overrides`, `What can still be logged` subsections).
- `error-log.md` — the `Error log` section (including its subsections).
- `server-identity.md` — the `Server identity` section (including its subsections).
- `stray-output.md` — the `Stray output` section (including its subsections).
- `php-error-output.md` — the `PHP error output` section (including its subsections).

The hub (`docs/guides/tent/reference.md`) keeps a short overview and links to each section file; it does not duplicate their content.

### Backward compatibility

Grep the repo for every link/anchor into `reference.md` (including `reference.md#<anchor>` fragments and any absolute `https://github.com/darthjee/tent/blob/main/...` URLs) and update them to point at the correct new section file, or the hub if the content stays there. No compatibility shim — links are updated directly.

Known inbound references as of this writing (non-exhaustive — re-grep before editing):
- `docs/creating-middlewares.md`
- `docs/request-handlers.md`
- `docs/agents/dev-app.md`
- `docs/agents/architecture.md`
- `docs/agents/specs.md`
- `docs/guides/tent/README.md`
- `docs/guides/tent/extending-tent.md`

## Benefits

- The reference guide becomes easier to navigate and to link into precisely.
- Establishes the hub-and-sections pattern (already used for specs under `docs/agents/specs/`) for developer-facing docs too.
