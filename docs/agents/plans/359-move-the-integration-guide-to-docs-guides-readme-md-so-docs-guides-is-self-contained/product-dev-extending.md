# Product-dev-extending Plan: Move the integration guide to docs/guides/README.md so docs/guides/ is self-contained

Main plan: [plan.md](plan.md)

## Shared contracts

- Produce `docs/guides/README.md` with `git mv docs/guides/how-to-use-tent.md docs/guides/README.md`. Leave no stub file at the old path.
- Keep the `**Minimum version:** [X.Y.Z](https://github.com/darthjee/tent/releases/tag/X.Y.Z)` line exactly as it is. `infra` points `scripts/bump_version.sh` at this file, and its `sed` pattern depends on that line.

## Implementation Steps

### Step 1 — Move the guide and make docs/guides/ self-contained

1. Run `git mv docs/guides/how-to-use-tent.md docs/guides/README.md`. Don't change its content: its `./tent/*.md` links already work from the new location.
2. In all 13 files in `docs/guides/tent/`, change `[← Back to How to Use darthjee/tent](../how-to-use-tent.md)` to `[← Back to How to Use darthjee/tent](../README.md)`.
3. Fix the five links that leave the folder (`../../request-handlers.md#...`):
   - `middlewares.md` (line 285) and `cache-configuration.md` (line 225), `#defaultproxyrequesthandler-default_proxy`: change them to `./request-handlers.md#default_proxy--recommended-proxy-handler`. That is the local page's heading "## `default_proxy` — recommended proxy handler".
   - `request-handlers.md` (line 14), `#middleware-order`: change it to `https://github.com/darthjee/tent/blob/main/docs/request-handlers.md#middleware-order`.
   - `request-handlers.md` (line 93), `#conditional-requests`: change it to `https://github.com/darthjee/tent/blob/main/docs/request-handlers.md#conditional-requests`.
   - `middlewares.md` (line 214), `#using-class-instead-of-type`: change it to `https://github.com/darthjee/tent/blob/main/docs/request-handlers.md#using-class-instead-of-type`.

Then check:
- `grep -rnE "\]\(\.\./\.\./" docs/guides` returns nothing.
- Every relative link under `docs/guides/` resolves to an existing file, and each anchor points to an existing heading.

### Step 2 — Update the docs index

In `docs/README.md` (line 9), change the link to `guides/README.md`. Keep its description.

## Files to Change

- `docs/guides/how-to-use-tent.md` → `docs/guides/README.md`: renamed with `git mv`, content unchanged.
- `docs/guides/tent/*.md` (all 13 files): the "Back to" link.
- `docs/guides/tent/request-handlers.md`, `docs/guides/tent/middlewares.md`, `docs/guides/tent/cache-configuration.md`: the links that leave the folder.
- `docs/README.md`: the index link.

## Notes

- Don't rewrite the guide's content, and don't move more of `docs/request-handlers.md` into `docs/guides/tent/`. Both are out of scope.
