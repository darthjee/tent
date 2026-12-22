# Create the five section files

Move each middleware's content out of `docs/guides/tent/middlewares.md` verbatim into its own new file under `docs/guides/tent/middlewares/`, promoting heading levels by one (the section's own H2 becomes H1; everything nested under it shifts up one level too), and fixing the links identified below. Add a `[← Back to Middlewares](../middlewares.md)` footer at the end of each new file (the pattern used by `docs/creating-middlewares/*.md`).

## Files to Change

- `docs/guides/tent/middlewares/file-cache.md` (new) — the `FileCacheMiddleware` section (original lines 12–82): H1 `` `FileCacheMiddleware` ``, with `### Cache matchers` → `## Cache matchers`, `### Evicting error responses (evictOn)` → `## Evicting error responses (evictOn)`, `### Cache file structure` → `## Cache file structure`, `#### The .tent-trash folder` → `### The .tent-trash folder`.
  - Fix the one outbound link that becomes cross-file: the note "There is no built-in cache expiry (see [`CacheStalenessMiddleware`](#cachestalenessmiddleware)...)" → `(cache-staleness.md#cachestalenessmiddleware)`.
  - Add the `../middlewares.md` back-link footer.

- `docs/guides/tent/middlewares/cache-staleness.md` (new) — the `CacheStalenessMiddleware` section (original lines 83–224): H1 `` `CacheStalenessMiddleware` ``, with `### Options` → `## Options`, `### When a refresh happens` → `## When a refresh happens`, `### Failed refreshes` → `## Failed refreshes`, `### Header filtering` → `## Header filtering`, `### Limitations of the refresh` → `## Limitations of the refresh`.
  - All of this section's existing `#options`, `#when-a-refresh-happens`, `#failed-refreshes`, `#limitations-of-the-refresh` links stay internal (same file) — no change needed, since the heading text, and therefore the anchor slug, is unchanged by the level promotion.
  - Fix two outbound links to `cache-configuration.md`, which moves one level deeper (`docs/guides/tent/` → `docs/guides/tent/middlewares/`), so both need a `../` prefix:
    - `[skipCache()](./cache-configuration.md#bypass-cache-from-a-middleware)` → `../cache-configuration.md#bypass-cache-from-a-middleware`
    - `[header filtering](./cache-configuration.md#filter-headers-stored-in-cache)` → `../cache-configuration.md#filter-headers-stored-in-cache`
  - The absolute link to `https://github.com/darthjee/tent/blob/main/docs/request-handlers/custom-handlers.md#using-class-instead-of-type` (in the "Limitations of the refresh" subsection) is unaffected — leave it as is.
  - Add the `../middlewares.md` back-link footer.

- `docs/guides/tent/middlewares/cache-cleanup.md` (new) — the `CacheCleanupMiddleware` section (original lines 225–267): H1 `` `CacheCleanupMiddleware` `` (no nested headings to promote).
  - Fix the link to the `.tent-trash` folder, which moves into `file-cache.md`: `[.tent-trash folder](#the-tent-trash-folder)` → `(file-cache.md#the-tent-trash-folder)`.
  - Fix the outbound link to `cache-configuration.md`: `[Path safety](./cache-configuration.md#path-safety)` → `../cache-configuration.md#path-safety`.
  - Add the `../middlewares.md` back-link footer.

- `docs/guides/tent/middlewares/filter-query-params.md` (new) — the `FilterQueryParamsMiddleware` section (original lines 268–288): H1 `` `FilterQueryParamsMiddleware` `` (no nested headings).
  - Fix the outbound link to `request-handlers.md`: `[Request Handlers](./request-handlers.md#default_proxy--recommended-proxy-handler)` → `../request-handlers.md#default_proxy--recommended-proxy-handler`.
  - Add the `../middlewares.md` back-link footer.

- `docs/guides/tent/middlewares/misc-middlewares.md` (new) — `SetHeadersMiddleware`, `RenameHeaderMiddleware`, `SetPathMiddleware` and `RedirectMiddleware` combined (original lines 289–352), each becoming its own H1 in this file, in the same order, with no cross-references between them to fix.
  - Drop the trailing `[← Back to How to Use darthjee/tent](README.md)` footer when moving this content — that footer is document-level nav for the hub, not part of `RedirectMiddleware`'s own content (see Step 02).
  - Add the `../middlewares.md` back-link footer instead.

Re-grep `docs/guides/tent/middlewares.md` right before making these edits, in case line numbers have shifted since planning.
