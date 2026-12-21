# Issue: Split docs/creating-middlewares.md into hub + section files

## Description
`docs/creating-middlewares.md` is to be restructured into a hub file plus section files, as part of the parent Epic #362. This is a docs-only change, owned by the `product-dev-extending` agent.

## Problem
- `docs/creating-middlewares.md` is 455 lines long, over the 300-line threshold flagged in #362.
- It mixes concepts, a how-to, configuration, a reference of the built-in middlewares and best practices in one file, which makes it hard to navigate and to link into precisely.

## Expected Behavior
- `docs/creating-middlewares.md` stays at the same path as a hub: a short intro plus one link and one-line summary per section file.
- The content lives in section files under `docs/creating-middlewares/`, each under 300 lines.
- No content is lost or reworded, and heading text is unchanged, so anchor slugs are preserved; only the file holding each anchor changes.
- Every relative link and anchor, inbound and outbound, resolves.

## Solution
Follow the hub-and-sections convention of #362, in the same way as the sibling split #363 (PR #370): the hub duplicates no section content, and in each section file the former H2 becomes the H1, with its subsections promoted accordingly.

Section files under `docs/creating-middlewares/`:

| File | Content moved from |
| --- | --- |
| `overview.md` | "What Are Middlewares?" and "Middleware Interface", kept as distinct H2s |
| `custom-middleware.md` | "How to Create a Custom Middleware", including the complete example |
| `configuration.md` | "Middleware Configuration" |
| `built-in-middlewares.md` | "Built-in Middlewares" (all six) |
| `best-practices.md` | "Best Practices", including "Output" and "Failures" |

### Links
Links are updated directly, with no compatibility shim. Re-grep for `creating-middlewares` (anchors and absolute `https://github.com/darthjee/tent/blob/main/...` URLs included) before editing.

- Outbound links in the moved content gain one directory level (`guides/tent/...` becomes `../guides/tent/...`), and links between sections point at the file that now holds the target, e.g. `built-in-middlewares.md#cachestalenessmiddleware`.
- Inbound references to a specific section are retargeted, code comments included. These are comment-only edits, made by `product-dev-extending` as part of this issue even though the files are in the `harness` and `tent` agents' areas:
  - `harness/configuration/SmokeOutputMiddleware.php` (`#output`) to `docs/creating-middlewares/best-practices.md#output`
  - `source/tests/support/middlewares/AddCorrelationIdMiddleware.php` ("Complete Example") to `docs/creating-middlewares/custom-middleware.md`
- `.claude/agents/product-dev-extending.md` lists the new `docs/creating-middlewares/` folder in its scope.
- General, anchor-less links stay on the hub and need no change: `README.md`, `AGENTS.md`, `docs/README.md`, `docs/agents/architecture.md`.
- The plans under `docs/agents/plans/310-*` are historical records and are left as they are; the path they mention still exists.

### Coordination
PR #370 (#363) edits two links in this file, to `reference.md#stray-output` and `reference.md#failed-requests`. Implementation waits until #370 is merged and starts from a `main` that contains it, so the moved content carries the retargeted links. The other siblings (#364, #366, #368, #369) are independent: whichever lands second retargets the links it finds.

## Benefits
- Each topic can be found, read and linked to on its own.
- Contributors and agents load only the section they need.
