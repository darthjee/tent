# Issue: Move the integration guide to docs/guides/README.md so docs/guides/ is self-contained

## Description

`docs/guides/how-to-use-tent.md` is the integration guide for applications that use the `darthjee/tent` image. Its table of contents links, with relative paths, to the topic pages in `docs/guides/tent/`. Each of those 13 pages ends with a `[← Back to How to Use darthjee/tent](../how-to-use-tent.md)` link.

## Problem

We want to reuse the guide in other projects by copying the `docs/guides/` folder into them. With the current layout:

- The guide's entry point is a file with a project-specific name (`how-to-use-tent.md`), not the folder's `README.md`. Because of that, a copied `docs/guides/` folder does not show it when someone opens the folder.
- Five links in `docs/guides/tent/` point outside the folder, to `../../request-handlers.md` (that is, `docs/request-handlers.md`). They break once the folder is copied:
  - `docs/guides/tent/request-handlers.md` (lines 14, 93)
  - `docs/guides/tent/middlewares.md` (lines 214, 285)
  - `docs/guides/tent/cache-configuration.md` (line 225)

## Expected Behavior

- `docs/guides/README.md` is the guide's entry point, and GitHub shows it when someone opens `docs/guides/`.
- `docs/guides/` has no relative link that points outside it. You can copy the folder into another project and every link still works.
- Nothing in the repository still points to `docs/guides/how-to-use-tent.md`.

## Solution

1. Move `docs/guides/how-to-use-tent.md` to `docs/guides/README.md` (`git mv`). Keep its relative links to `./tent/*.md`.
2. In all 13 files in `docs/guides/tent/`, change the "Back to" links to `[← Back to How to Use darthjee/tent](../README.md)`.
3. Fix the five links that leave the folder:
   - Where `docs/guides/tent/` already covers the section, point to that page:
     - `middlewares.md:285` and `cache-configuration.md:225` (`#defaultproxyrequesthandler-default_proxy`) → `./request-handlers.md#default_proxy--recommended-proxy-handler`
   - Where it does not, use absolute GitHub URLs (`https://github.com/darthjee/tent/blob/main/docs/request-handlers.md#<anchor>`):
     - `request-handlers.md:14` → `#middleware-order`
     - `request-handlers.md:93` → `#conditional-requests`
     - `middlewares.md:214` → `#using-class-instead-of-type`
4. Update every other reference to the old path:
   - `README.md` (line 19)
   - `docs/README.md` (line 9)
   - `DOCKERHUB_DESCRIPTION.md` (line 182, absolute GitHub URL → `.../blob/main/docs/guides/README.md`)
   - `.claude/agents/product-dev-extending.md` (line 14, its scope list)
   - `scripts/bump_version.sh` (line 10, `HOW_TO_USE=...`): this script rewrites the guide's **Minimum version** line on each release, so it must point to `docs/guides/README.md`

### Scope boundaries

- In scope: the move, all links inside `docs/guides/`, and every reference to the old path listed above.
- Out of scope: rewriting the guide's content, moving more of `docs/request-handlers.md` into `docs/guides/tent/`, and adding a CI link check.
- No stub file is left at the old path. A stub would be one more file in the folder that gets copied. Old external links to `how-to-use-tent.md` will return 404. Docker Hub gets the new link through the `DOCKERHUB_DESCRIPTION.md` update.

### Testing strategy

- `grep -rn "how-to-use-tent" .` (excluding `.git`) returns nothing.
- `grep -rnE "\]\(\.\./\.\./" docs/guides` returns nothing.
- Every relative link in `docs/guides/` resolves to an existing file, and every anchor points to an existing heading.
- `scripts/bump_version.sh` still updates the **Minimum version** line in `docs/guides/README.md`.

## Benefits

- Other projects can copy `docs/guides/` as-is and get a working, browsable Tent integration guide.
- Release bumps keep updating the guide's minimum version.
