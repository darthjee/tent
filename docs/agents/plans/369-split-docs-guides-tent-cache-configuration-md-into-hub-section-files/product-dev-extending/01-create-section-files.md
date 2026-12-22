# Create the section files

Create `docs/guides/tent/cache-configuration/` and move the body of `docs/guides/tent/cache-configuration.md` into six files, grouped by topic. Copy the text verbatim — same prose, same code blocks, same block quotes — changing only what this step lists.

Source line ranges refer to `docs/guides/tent/cache-configuration.md` as it stands before this step (310 lines).

| Section file | `#` title | Headings moved | Source lines |
|---|---|---|---|
| `enabling.md` | `Enabling and Disabling the Cache` | Cache enabled (default), Cache disabled, Custom cache location and codes | 3–52 |
| `bypassing.md` | `Bypassing the Cache` | Bypass cache with request header, Bypass cache from a middleware | 54–120 |
| `path-limits.md` | `Cache Path Safety and Length` | Path safety, Path length | 122–159 |
| `stored-responses.md` | `What Gets Stored in Cache` | Require header before caching, Filter headers stored in cache | 161–227 |
| `manual-setup.md` | ``Manual `FileCacheMiddleware` setup`` | Manual `FileCacheMiddleware` setup | 229–271 |
| `request-hashing.md` | `Custom cache hash generator` | Custom cache hash generator | 273–308 |

## Headings

- **The four grouped files** (`enabling.md`, `bypassing.md`, `path-limits.md`, `stored-responses.md`) get the new `#` title from the table and keep every original heading at `##`, as `docs/guides/tent/reference/overview.md` does.
- **The two single-heading files** (`manual-setup.md`, `request-hashing.md`) use the original heading text as the file's `#` title and drop the now-duplicate `##` line. The anchor fragment is unchanged, since it comes from the heading text.
- Do not reword any heading. Every anchor fragment in the repo depends on the exact text.

## Links inside the moved content

The section files sit one folder deeper than the original, so every relative link needs one more `../`:

| Was | Becomes | Lands in |
|---|---|---|
| `./middlewares/cache-cleanup.md#cachecleanupmiddleware` | `../middlewares/cache-cleanup.md#cachecleanupmiddleware` | `path-limits.md` |
| `./middlewares/cache-staleness.md#cachestalenessmiddleware` | `../middlewares/cache-staleness.md#cachestalenessmiddleware` | `path-limits.md`, `stored-responses.md`, `manual-setup.md` |
| `./middlewares/cache-staleness.md#failed-refreshes` | `../middlewares/cache-staleness.md#failed-refreshes` | `stored-responses.md` |
| `middlewares/filter-query-params.md#filterqueryparamsmiddleware` (no `./`) | `../middlewares/filter-query-params.md#filterqueryparamsmiddleware` | `request-hashing.md` |
| `./creating-request-hashers.md` | `../creating-request-hashers.md` | `path-limits.md`, `request-hashing.md` |

Two links need no change:

- The absolute `https://github.com/darthjee/tent/blob/main/docs/request-handlers/default-proxy.md#defaultproxyrequesthandler-default_proxy` link in "Filter headers stored in cache".
- `[Path safety](#path-safety)` in "Path length" — both headings land in `path-limits.md`, so it stays an in-file anchor.

## Back-link

Each section file ends with `[← Back to Cache Configuration](../cache-configuration.md)`, matching the section files #368 created in `docs/guides/tent/middlewares/`.

## Files to Change

- `docs/guides/tent/cache-configuration/enabling.md` — new; lines 3–52 of the original.
- `docs/guides/tent/cache-configuration/bypassing.md` — new; lines 54–120.
- `docs/guides/tent/cache-configuration/path-limits.md` — new; lines 122–159.
- `docs/guides/tent/cache-configuration/stored-responses.md` — new; lines 161–227.
- `docs/guides/tent/cache-configuration/manual-setup.md` — new; lines 229–271.
- `docs/guides/tent/cache-configuration/request-hashing.md` — new; lines 273–308.
