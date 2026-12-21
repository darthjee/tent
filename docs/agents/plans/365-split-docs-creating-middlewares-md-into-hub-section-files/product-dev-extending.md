# Product Dev Extending Plan: Split docs/creating-middlewares.md into hub + section files

Main plan: [plan.md](plan.md)

## Overview
Docs-only restructuring: one hub plus five section files, with every affected link and reference updated. No content is lost or reworded.

## Context
Part of Epic #362. The precedent is #363 (PR #370, merged): `docs/guides/tent/reference.md` and `docs/guides/tent/reference/` show the hub style to follow. PR #370 also retargeted two links in this file, so the branch must contain it before starting: `docs/creating-middlewares.md` must link to `guides/tent/reference/stray-output.md`.

## Implementation Steps

### Step 1 — Create the section files and the hub
Move the content into `docs/creating-middlewares/`:

| File | H1 | Content |
| --- | --- | --- |
| `overview.md` | `Overview` | `What Are Middlewares?` and `Middleware Interface`, kept as H2s, with the two method headings kept as H3s |
| `custom-middleware.md` | `How to Create a Custom Middleware` | that section |
| `configuration.md` | `Middleware Configuration` | that section |
| `built-in-middlewares.md` | `Built-in Middlewares` | that section, all six middlewares |
| `best-practices.md` | `Best Practices` | that section, including `Output` and `Failures` |

- Except in `overview.md`, the former H2 becomes the H1 and its subsections go up one level. Heading text never changes, so the anchor slugs are preserved.
- Prose, code blocks and tables move verbatim. The `---` separators between sections and the table of contents are dropped.
- Rewrite relative links for the extra directory level: `guides/tent/...` to `../guides/tent/...`, `file-cache-middleware-matchers.md` to `../file-cache-middleware-matchers.md`, `request-handlers.md` to `../request-handlers.md`.
- In `best-practices.md`, `#cachestalenessmiddleware` becomes `built-in-middlewares.md#cachestalenessmiddleware`.

Rewrite `docs/creating-middlewares.md` as the hub: the H1, the existing intro paragraph, and one bullet per section file with a one-line summary. It holds no section content.

### Step 2 — Retarget inbound references and verify
Re-grep the repo for `creating-middlewares`, absolute `blob/main` URLs included, then update the references to a specific section:

- `harness/configuration/SmokeOutputMiddleware.php`: `docs/creating-middlewares.md#output` to `docs/creating-middlewares/best-practices.md#output`.
- `source/tests/support/middlewares/AddCorrelationIdMiddleware.php`: the "Complete Example" now lives in `docs/creating-middlewares/custom-middleware.md`.
- `.claude/agents/product-dev-extending.md`: add `docs/creating-middlewares/*.md` to the scope list.

Leave the anchor-less links in `README.md`, `AGENTS.md`, `docs/README.md` and `docs/agents/architecture.md`, which still resolve to the hub, and the historical `docs/agents/plans/310-*` files.

Then verify:

- Diff the original body against the concatenated section files, ignoring heading levels and link targets. The only differences should be the added `Overview` title, the dropped table of contents and the dropped separators.
- Every relative link and anchor in the hub, the section files and the edited docs resolves to a real file and heading.
- Every section file is under 300 lines.
- `git diff` shows only comment changes in the two PHP files.

## Files to Change
- `docs/creating-middlewares.md` — becomes the hub
- `docs/creating-middlewares/overview.md` — new
- `docs/creating-middlewares/custom-middleware.md` — new
- `docs/creating-middlewares/configuration.md` — new
- `docs/creating-middlewares/built-in-middlewares.md` — new
- `docs/creating-middlewares/best-practices.md` — new
- `harness/configuration/SmokeOutputMiddleware.php` — comment only
- `source/tests/support/middlewares/AddCorrelationIdMiddleware.php` — comment only
- `.claude/agents/product-dev-extending.md` — scope list

## CI Checks
- `source/`: `docker compose run --rm tent_tests composer tests` (CI job: `unit_test`)
- `source/`: `docker compose run --rm tent_tests composer lint` (CI job: `checks`)

## Notes
- The two PHP comments are in the `tent` and `harness` agents' areas. The user agreed that `product-dev-extending` edits them here, since only comments change.
- Siblings #364, #368 and #369 move targets this content links to (`request-handlers.md`, `guides/tent/middlewares.md`, `guides/tent/cache-configuration.md`). If one merges first, use its new paths; otherwise it retargets the links in these section files.
- Wording problems noticed in the moved content are out of scope; report them instead of fixing them here.
