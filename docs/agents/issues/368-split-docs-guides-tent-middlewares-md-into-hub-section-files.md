# Issue: Split docs/guides/tent/middlewares.md into hub + section files

## Description

Part of Epic #362. This is a documentation-only restructure of `docs/guides/tent/middlewares.md`, owned by the `product-dev-extending` agent.

## Problem

`docs/guides/tent/middlewares.md` is 352 lines long, over the 300-line threshold flagged in the parent Epic (#362). It covers 8 middlewares in one file, several with their own subsections — `CacheStalenessMiddleware` alone spans ~142 lines — making it hard to navigate and to link into precisely.

## Expected Behavior

- `docs/guides/tent/middlewares.md` stays at the same path as a hub file (overview + links).
- Its content lives in `docs/guides/tent/middlewares/<section>.md` files, each well under 300 lines, with no information lost.
- Every inbound link and anchor resolves. No compatibility shim is added.

## Solution

Follow the hub-and-sections convention agreed in #362.

### Section files

Five files under `docs/guides/tent/middlewares/`:

- `file-cache.md`: the `FileCacheMiddleware` section, including `Cache matchers`, `Evicting error responses (evictOn)`, `Cache file structure`, and the `.tent-trash` folder subsections (~71 lines).
- `cache-staleness.md`: the `CacheStalenessMiddleware` section, including `Options`, `When a refresh happens`, `Failed refreshes`, `Header filtering`, and `Limitations of the refresh` (~142 lines).
- `cache-cleanup.md`: the `CacheCleanupMiddleware` section (~43 lines).
- `filter-query-params.md`: the `FilterQueryParamsMiddleware` section (~21 lines), kept separate because it carries its own inbound anchor.
- `misc-middlewares.md`: `SetHeadersMiddleware`, `RenameHeaderMiddleware`, `SetPathMiddleware` and `RedirectMiddleware` combined (~64 lines total) — the four middlewares too small to warrant their own file.

As in prior splits (#364, #367), each section's main heading becomes an H1 with the same text, so GitHub's text-based anchors stay unchanged. This is what lets `CacheStalenessMiddleware`'s subsections (`Failed refreshes`, `Limitations of the refresh`) keep their existing anchors by staying together in `cache-staleness.md`.

The hub (`docs/guides/tent/middlewares.md`) keeps only the short overview (what middlewares do, and that they apply in configuration order) and links to each section file, replacing the full content.

### Links

Grep the repo for every link/anchor into `middlewares.md` and point each at the correct section file, or the hub if the content stays there. No compatibility shim — links are updated directly. No absolute `https://github.com/darthjee/tent/blob/main/...` URL points into this file as of this writing.

The original "known inbound references" list for this issue was stale — re-grepping found most of those files (`AGENTS.md`, `docs/README.md`, `docs/agents/architecture.md`, `docs/agents/flow.md`, `docs/guides/tent/reference.md`, `docs/guides/tent/defining-rules.md`, `docs/guides/tent/frontend-dev-mode.md`, `docs/guides/tent/host-header.md`, `docs/guides/tent/extending-tent.md`, `docs/guides/tent/creating-request-hashers.md`, the `docs/agents/plans/...` files, `docs/creating-middlewares.md`) do not actually link into `docs/guides/tent/middlewares.md` at all — they either link to the unrelated `docs/creating-middlewares.md`, or just mention the file by name in plain text. **Re-grep before editing** rather than trusting this list either.

Actual inbound links as of this writing:

- `docs/file-cache-middleware-matchers.md` — `guides/tent/middlewares.md#cachestalenessmiddleware` → `cache-staleness.md`
- `docs/guides/tent/cache-configuration.md` — `./middlewares.md#cachecleanupmiddleware` → `cache-cleanup.md`; `./middlewares.md#cachestalenessmiddleware` (three occurrences) → `cache-staleness.md`; `./middlewares.md#failed-refreshes` → `cache-staleness.md`; `middlewares.md#filterqueryparamsmiddleware` → `filter-query-params.md`
- `docs/guides/tent/request-handlers.md` — `middlewares.md#filterqueryparamsmiddleware` → `filter-query-params.md`
- `docs/guides/tent/reference/stray-output.md` — `../middlewares.md#cachestalenessmiddleware` → `cache-staleness.md`
- `docs/creating-middlewares/best-practices.md` — `../guides/tent/middlewares.md#limitations-of-the-refresh` → `cache-staleness.md`
- `docs/creating-middlewares/built-in-middlewares.md` — `../guides/tent/middlewares.md#failed-refreshes`, `#cachestalenessmiddleware`, and `#limitations-of-the-refresh` → all `cache-staleness.md`
- `docs/request-handlers/default-proxy.md` — `../guides/tent/middlewares.md#cachestalenessmiddleware` → `cache-staleness.md`
- `docs/request-handlers/upstream-failures.md` — `../guides/tent/middlewares.md#limitations-of-the-refresh` and `#failed-refreshes` → both `cache-staleness.md`

Stays valid as-is (links the hub, no anchor): `docs/guides/tent/README.md`.

An outbound link inside the moved content itself (`docs/guides/tent/middlewares.md:214`, to `https://github.com/darthjee/tent/blob/main/docs/request-handlers/custom-handlers.md#using-class-instead-of-type`) is absolute and unaffected by the move, but double-check it still resolves from wherever it lands (`file-cache.md`).

### Ordering

Issue #369 (open, splitting `docs/guides/tent/cache-configuration.md`) is independent per the Epic, but both issues touch `cache-configuration.md`'s lines closely — this issue updates its outbound links into `middlewares.md`, #369 restructures the whole file. If both are worked in parallel, expect a merge conflict there; whichever merges first, the other should re-grep and fix up the links afterward.

## Benefits

- Each middleware gets its own page, easier to navigate and to link into precisely.
- `CacheStalenessMiddleware`, the largest and most heavily cross-referenced section, gets room to breathe without dragging seven other middlewares along in every link.
- Keeps developer-facing docs consistent with the hub-and-sections pattern of #362.
