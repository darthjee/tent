# Issue: Split docs/guides/tent/cache-configuration.md into hub + section files

## Description

Part of Epic #362, and the last of its seven files. The precedent to follow is #363 (`docs/guides/tent/reference.md`) for the hub's shape — a one-line intro, then one bullet per section file with a short description of what it covers — and #368 (`docs/guides/tent/middlewares.md`), which split the sibling file in the same folder and already retargeted the links that pointed from this file into it.

## Problem

`docs/guides/tent/cache-configuration.md` is 310 lines long, over the 300-line threshold set in #362.

## Expected Behavior

- `docs/guides/tent/cache-configuration.md` is a hub that links to every section file, and no resulting file exceeds 300 lines.
- Each section file has a title and a link back to the hub.
- Every relative link and anchor in the hub, the section files and the files that link to them resolves to an existing file and heading.
- No content is lost: comparing the old file with the hub and section files combined shows only the differences allowed under Scope.

## Solution

Turn `docs/guides/tent/cache-configuration.md` into a hub (overview + links) at the same path, and move its content into section files under `docs/guides/tent/cache-configuration/`:

| Section file | Content moved from `cache-configuration.md` | Approx. lines |
|---|---|---|
| `enabling.md` | Cache enabled (default), Cache disabled, Custom cache location and codes | 50 |
| `bypassing.md` | Bypass cache with request header, Bypass cache from a middleware | 67 |
| `path-limits.md` | Path safety, Path length | 38 |
| `stored-responses.md` | Require header before caching, Filter headers stored in cache | 67 |
| `manual-setup.md` | Manual `FileCacheMiddleware` setup | 43 |
| `request-hashing.md` | Custom cache hash generator | 36 |

Nothing stays in the hub: the file has no intro text before its first `## Cache enabled (default)` heading, so the hub gets a new one-line intro written for it, as in #363.

Sections are grouped by topic rather than one file per heading, because most headings are a paragraph plus one example and would produce many tiny files. The groupings follow the pairs the text itself contrasts: `skip_cache_header` with `skipCache()` in `bypassing.md`, and `require_cache_header` with the header filter in `stored-responses.md` (the paragraph at the end of "Filter headers stored in cache" explicitly contrasts the two option families). "Custom cache hash generator" is kept out of `manual-setup.md` because `request_hasher` applies to `default_proxy` and to a manual `FileCacheMiddleware` entry alike.

This file is owned by the `product-dev-extending` agent.

### Scope

In scope:
- Moving the content and creating the hub.
- Fixing the links into, out of and within the moved content.

Out of scope:
- Rewriting, correcting or updating the content. The text moves verbatim, except for links, heading levels, and each section file's title and optional short intro. Stale content found on the way gets its own issue.
- Renaming headings. Keeping their text keeps the anchor fragments unchanged, so only the file part of each link changes.
- Updating `docs/agents/plans/**` — those are historical records, left as is, the same way #365 and #368 left theirs.

### Links

No compatibility shim: links are updated directly. Re-grep before editing, including for absolute `https://github.com/darthjee/tent/blob/main/...` URLs (none point to this file as of this writing).

**Inbound links that must change** (they use anchors):

| File | Anchor | New target |
|---|---|---|
| `docs/creating-middlewares/built-in-middlewares.md` | `#bypass-cache-from-a-middleware` | `../guides/tent/cache-configuration/bypassing.md` |
| `docs/creating-middlewares/best-practices.md` | `#bypass-cache-from-a-middleware` | `../guides/tent/cache-configuration/bypassing.md` |
| `docs/guides/tent/middlewares/cache-cleanup.md` | `#path-safety` | `../cache-configuration/path-limits.md` |
| `docs/guides/tent/middlewares/cache-staleness.md` | `#bypass-cache-from-a-middleware` | `../cache-configuration/bypassing.md` |
| `docs/guides/tent/middlewares/cache-staleness.md` | `#filter-headers-stored-in-cache` | `../cache-configuration/stored-responses.md` |

**Inbound references that stay valid** (they point to the hub path): the `docs/guides/tent/README.md` bullet, and the plans for #306 and #310. The plans are historical records, so leave them as is. The README bullet is reworded to say the page is now a hub, the way #363 reworded the `reference.md` bullet.

**Links inside the moved content:**
- Relative links need one more `../`, since the section files are one folder deeper: `./middlewares/cache-cleanup.md#...`, `./middlewares/cache-staleness.md#...` and `middlewares/filter-query-params.md#...` become `../middlewares/...`, and `./creating-request-hashers.md` becomes `../creating-request-hashers.md`.
- The absolute `https://github.com/darthjee/tent/blob/main/docs/request-handlers/default-proxy.md#...` link in "Filter headers stored in cache" is unaffected.
- The same-page `[Path safety](#path-safety)` link in "Path length" stays an in-file anchor, since both headings land in `path-limits.md`.
- The hub keeps `[← Back to How to Use darthjee/tent](README.md)`; each section file ends with `[← Back to Cache Configuration](../cache-configuration.md)`, matching the section files created by #368.

### Agent scope file

`.claude/agents/product-dev-extending.md` lists `docs/guides/tent/*.md`, which does not cover the new subfolder. #365 added a line for `docs/creating-middlewares/*.md` when it created that folder, but #363 and #368 created `docs/guides/tent/reference/` and `docs/guides/tent/middlewares/` without adding one. Close the gap once here: replace the `docs/guides/tent/*.md` entry with one that covers the topic pages and their section folders, so `reference/`, `middlewares/` and `cache-configuration/` are all in scope.

## Benefits

- Each cache topic is a page a reader can open on its own, instead of one 310-line scroll.
- Completes Epic #362: every file in its size report is then under the 300-line threshold.
- Inbound anchors become links to a focused page rather than a jump into the middle of a long file.
