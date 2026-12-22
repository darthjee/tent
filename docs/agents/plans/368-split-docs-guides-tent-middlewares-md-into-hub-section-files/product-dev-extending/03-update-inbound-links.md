# Update inbound links across the repo

Re-grep the repo for every `middlewares.md` reference (plain and with `#<anchor>` fragments; there is no absolute `https://github.com/darthjee/tent/blob/main/...` URL into this file as of planning time) and retarget each to the correct new section file. No compatibility shim.

## Files to Change

- `docs/file-cache-middleware-matchers.md` — `guides/tent/middlewares.md#cachestalenessmiddleware` → `guides/tent/middlewares/cache-staleness.md#cachestalenessmiddleware`.
- `docs/guides/tent/cache-configuration.md` —
  - `./middlewares.md#cachecleanupmiddleware` → `./middlewares/cache-cleanup.md#cachecleanupmiddleware`
  - `./middlewares.md#cachestalenessmiddleware` (three occurrences) → `./middlewares/cache-staleness.md#cachestalenessmiddleware`
  - `./middlewares.md#failed-refreshes` → `./middlewares/cache-staleness.md#failed-refreshes`
  - `middlewares.md#filterqueryparamsmiddleware` → `middlewares/filter-query-params.md#filterqueryparamsmiddleware`
  - Re-grep this file specifically before editing — issue #369 may have already restructured it by the time this is implemented; if so, retarget whichever file(s) now hold these lines instead.
- `docs/guides/tent/request-handlers.md` — `middlewares.md#filterqueryparamsmiddleware` → `middlewares/filter-query-params.md#filterqueryparamsmiddleware`.
- `docs/guides/tent/reference/stray-output.md` — `../middlewares.md#cachestalenessmiddleware` → `../middlewares/cache-staleness.md#cachestalenessmiddleware`.
- `docs/creating-middlewares/best-practices.md` — `../guides/tent/middlewares.md#limitations-of-the-refresh` → `../guides/tent/middlewares/cache-staleness.md#limitations-of-the-refresh`.
- `docs/creating-middlewares/built-in-middlewares.md` — all three of `../guides/tent/middlewares.md#failed-refreshes`, `#cachestalenessmiddleware`, and `#limitations-of-the-refresh` → the matching anchor in `../guides/tent/middlewares/cache-staleness.md`.
- `docs/request-handlers/default-proxy.md` — `../guides/tent/middlewares.md#cachestalenessmiddleware` → `../guides/tent/middlewares/cache-staleness.md#cachestalenessmiddleware`.
- `docs/request-handlers/upstream-failures.md` — both `../guides/tent/middlewares.md#limitations-of-the-refresh` and `#failed-refreshes` → the matching anchor in `../guides/tent/middlewares/cache-staleness.md`.

Leave `docs/guides/tent/README.md`'s plain `[Middlewares](middlewares.md)` link (no anchor) unchanged — it targets the hub, which stays at the same path.

After editing, grep once more for `middlewares.md#` and `middlewares.md)` across the repo to confirm nothing was missed, and spot-check a few of the new anchors (section heading text unchanged by the H2→H1 promotion, so the anchor slugs match what these links already expect).
