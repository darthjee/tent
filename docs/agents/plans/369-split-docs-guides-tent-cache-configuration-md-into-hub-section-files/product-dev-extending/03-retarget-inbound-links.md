# Retarget the inbound links

Re-grep for `cache-configuration` across the repo before editing — the list in the issue was written against an earlier tree, and more links may have appeared. Include absolute `https://github.com/darthjee/tent/blob/main/...` URLs in the grep; none pointed at this file when the issue was written.

## Anchored links — must move to a section file

Each of these keeps its anchor and changes only the file part of the path:

| File | Current target | New target |
|---|---|---|
| `docs/creating-middlewares/built-in-middlewares.md` | `../guides/tent/cache-configuration.md#bypass-cache-from-a-middleware` | `../guides/tent/cache-configuration/bypassing.md#bypass-cache-from-a-middleware` |
| `docs/creating-middlewares/best-practices.md` | `../guides/tent/cache-configuration.md#bypass-cache-from-a-middleware` | `../guides/tent/cache-configuration/bypassing.md#bypass-cache-from-a-middleware` |
| `docs/guides/tent/middlewares/cache-cleanup.md` | `../cache-configuration.md#path-safety` | `../cache-configuration/path-limits.md#path-safety` |
| `docs/guides/tent/middlewares/cache-staleness.md` | `../cache-configuration.md#bypass-cache-from-a-middleware` | `../cache-configuration/bypassing.md#bypass-cache-from-a-middleware` |
| `docs/guides/tent/middlewares/cache-staleness.md` | `../cache-configuration.md#filter-headers-stored-in-cache` | `../cache-configuration/stored-responses.md#filter-headers-stored-in-cache` |

## Hub link — target unchanged, text reworded

`docs/guides/tent/README.md` line 17 links the hub path, which still resolves, so the link itself stays. Reword the description to say the page is now a hub linking one section file per topic, then summarize the topics — the way #363 reworded the `reference.md` bullet on line 23. Keep the bullet's `[Cache Configuration](cache-configuration.md)` link text and target exactly as they are.

## Left untouched

`docs/agents/plans/306-cachestalenessmiddleware-optionally-evict-the-entry-when-a-background-refresh-fails/tent/04-documentation.md` and `docs/agents/plans/310-processingrequest-proxy-internal-cache-skip-flag-honoured-by-filecachemiddleware/product-dev-extending.md` both mention `cache-configuration.md`. They are historical records of finished work, so they stay as they are.

## Verify

After editing, re-grep for `cache-configuration` and confirm every remaining hit is either the hub path (README, the plan files above) or a section-file path that exists on disk, and that each anchor matches a heading in the file it points at.

## Files to Change

- `docs/creating-middlewares/built-in-middlewares.md` — retarget the `#bypass-cache-from-a-middleware` link.
- `docs/creating-middlewares/best-practices.md` — retarget the `#bypass-cache-from-a-middleware` link.
- `docs/guides/tent/middlewares/cache-cleanup.md` — retarget the `#path-safety` link.
- `docs/guides/tent/middlewares/cache-staleness.md` — retarget both links.
- `docs/guides/tent/README.md` — reword the Cache Configuration bullet's description; link unchanged.
