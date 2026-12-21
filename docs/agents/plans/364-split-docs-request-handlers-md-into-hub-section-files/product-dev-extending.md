# Product Dev Extending Plan: Split docs/request-handlers.md into hub + section files

Main plan: [plan.md](plan.md)

## Overview

Move the content of `docs/request-handlers.md` verbatim into five section files, keep a short hub at the same path, and fix the links affected by the move.

## Context

Part of Epic #362 (hub-and-sections convention). PR #370 (#363) does the same split for `docs/guides/tent/reference.md` and is the style precedent. It also edits the last line of the `Output` section, which this plan moves.

**Prerequisite:** PR #370 must be merged, and this branch updated from `main`, before starting. Check that `docs/guides/tent/reference/stray-output.md` exists. If it does not, stop and report it as a blocker.

## Implementation Steps

### Step 1 — Create the section files and reduce the hub

Create these files under `docs/request-handlers/`:

| File | H1 | Source H2 |
|---|---|---|
| `default-proxy.md` | ``DefaultProxyRequestHandler (`default_proxy`)`` | same |
| `proxy.md` | ``ProxyRequestHandler (`proxy`)`` | same |
| `upstream-failures.md` | `Upstream failures and timeouts` | same |
| `static.md` | ``StaticFileHandler (`static`)`` | same |
| `custom-handlers.md` | `Custom Handlers` (new) | ``Using `class` Instead of `type` `` and `Output`, both kept as H2 |

Rules:

- Copy the text and PHP examples verbatim. Do not reword.
- In the first four files the source H2 becomes the H1 with the same text, so its anchor is unchanged, and each H3 becomes an H2.
- Drop the `---` separators that sat between the old H2 sections.
- Prefix the outbound relative links with `../`, for example `guides/tent/middlewares.md#cachestalenessmiddleware` becomes `../guides/tent/middlewares.md#cachestalenessmiddleware`. They are in `default-proxy.md` (1), `upstream-failures.md` (2) and `custom-handlers.md` (2, to `../guides/tent/reference/stray-output.md`).

Reduce `docs/request-handlers.md` to:

- the H1 and intro sentence;
- a link list replacing `## Table of Contents`, with one line per section file and a short description, in the style of the `reference.md` hub;
- `## Overview`, `## Which Handler Should I Use?`, `## Middleware Order` and `## MissingRequestHandler (404 Fallback)`, unchanged.

### Step 2 — Update inbound links and verify

Retarget the three links whose content moved, keeping the absolute `https://github.com/darthjee/tent/blob/main/docs/` form used by the guide:

| File | Old target | New target |
|---|---|---|
| `docs/guides/tent/request-handlers.md` | `request-handlers.md#conditional-requests` | `request-handlers/static.md#conditional-requests` |
| `docs/guides/tent/middlewares.md` | `request-handlers.md#using-class-instead-of-type` | `request-handlers/custom-handlers.md#using-class-instead-of-type` |
| `docs/guides/tent/cache-configuration.md` | `request-handlers.md#defaultproxyrequesthandler-default_proxy` | `request-handlers/default-proxy.md#defaultproxyrequesthandler-default_proxy` |

Then verify:

- Run `grep -rnE 'request-handlers\.md' . --exclude-dir=.git --exclude-dir=node_modules --exclude-dir=vendor` again. Any link to `docs/request-handlers.md` with an anchor must use one that stays in the hub (`#middleware-order`, `#overview`, `#which-handler-should-i-use`, `#missingrequesthandler-404-fallback`).
- Check that every relative link and anchor in the hub and the five section files resolves.
- Compare the old file (`git show origin/main:docs/request-handlers.md`) with the hub and section files together. The only differences should be heading levels, link targets, separators, the table of contents replaced by the link list, and the new `Custom Handlers` H1.

## Files to Change

- `docs/request-handlers.md`: reduced to the hub
- `docs/request-handlers/default-proxy.md`: new
- `docs/request-handlers/proxy.md`: new
- `docs/request-handlers/upstream-failures.md`: new
- `docs/request-handlers/static.md`: new
- `docs/request-handlers/custom-handlers.md`: new
- `docs/guides/tent/request-handlers.md`: one link
- `docs/guides/tent/middlewares.md`: one link
- `docs/guides/tent/cache-configuration.md`: one link

## Notes

- `docs/guides/tent/request-handlers.md` is a different file with the same name. Links to it, such as the ones in `docs/guides/tent/README.md` and `docs/guides/tent/middlewares.md` (`./request-handlers.md#default_proxy--recommended-proxy-handler`), must not change.
- `docs/README.md`, `AGENTS.md`, `docs/agents/architecture.md`, `docs/creating-middlewares.md` and `.claude/agents/product-dev-extending.md` point at the hub or `#middleware-order` and need no edit.
- `docs/agents/plans/315-*` is a historical record and is left unchanged.
- The absolute GitHub links resolve only once the change is on `main`.
- Sibling issues #365, #368 and #369 split files that link to or from this one. Re-run the grep after updating from `main`, because targets may have moved.
