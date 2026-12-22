# Plan: Split docs/guides/tent/middlewares.md into hub + section files

Issue: [368-split-docs-guides-tent-middlewares-md-into-hub-section-files.md](../issues/368-split-docs-guides-tent-middlewares-md-into-hub-section-files.md)

## Overview

`docs/guides/tent/middlewares.md` is 352 lines, documenting 8 middlewares. Split it into a hub (overview + links, kept at the same path) plus five section files under `docs/guides/tent/middlewares/`, moving content verbatim apart from heading levels and link targets. No compatibility shim: every link/anchor is re-pointed directly.

## Context

Current H2 sections and their line spans in `docs/guides/tent/middlewares.md`:

- `FileCacheMiddleware` (12–82, ~71 lines) — with `### Cache matchers`, `### Evicting error responses (evictOn)`, `### Cache file structure`, `#### The .tent-trash folder`.
- `CacheStalenessMiddleware` (83–224, ~142 lines) — with `### Options`, `### When a refresh happens`, `### Failed refreshes`, `### Header filtering`, `### Limitations of the refresh`.
- `CacheCleanupMiddleware` (225–267, ~43 lines).
- `FilterQueryParamsMiddleware` (268–288, ~21 lines).
- `SetHeadersMiddleware` (289–306, ~18 lines), `RenameHeaderMiddleware` (307–322, ~16), `SetPathMiddleware` (323–337, ~15), `RedirectMiddleware` (338–352, ~15 — ends with the file's `[← Back to How to Use darthjee/tent](README.md)` footer).

Target section files (five, under `docs/guides/tent/middlewares/`):

- `file-cache.md` ← `FileCacheMiddleware`
- `cache-staleness.md` ← `CacheStalenessMiddleware`
- `cache-cleanup.md` ← `CacheCleanupMiddleware`
- `filter-query-params.md` ← `FilterQueryParamsMiddleware`
- `misc-middlewares.md` ← `SetHeadersMiddleware`, `RenameHeaderMiddleware`, `SetPathMiddleware`, `RedirectMiddleware` combined

**Heading promotion rule** (same transform used in #364/PR #371 for `docs/request-handlers.md`): each section's own H2 becomes H1 (same text, so the GitHub anchor slug is unchanged — anchors are text-based, not level-based), and every heading nested under it is promoted by exactly one level (H3 → H2, H4 → H3). `misc-middlewares.md` combines four H2s, each becoming its own H1 in the new file (no further promotion needed since none of them have subheadings).

## Steps

- [01 — Create the five section files](product-dev-extending/01-create-section-files.md)
- [02 — Rewrite the hub](product-dev-extending/02-rewrite-hub.md)
- [03 — Update inbound links across the repo](product-dev-extending/03-update-inbound-links.md)

## Notes

- Re-grep before editing in every step below — these line numbers and link lists reflect the repo as explored during planning, not a guarantee the file hasn't moved by implementation time.
- Issue #369 (open, splitting `docs/guides/tent/cache-configuration.md`) touches that same file's lines (Step 3 below edits several `middlewares.md#<anchor>` links inside it). If #369 is worked in parallel, expect a merge conflict there; re-grep and re-verify Step 3's links against whatever shape `cache-configuration.md` is in by the time this merges.
- No CI job runs against docs changes (`.circleci/config.yml` only lints PHP/JS code), so no `## CI Checks` section applies here.
