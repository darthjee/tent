# Issue: Split docs/request-handlers.md into hub + section files

## Description

Part of the docs-restructuring Epic #362: `docs/request-handlers.md` is one of 7 files flagged as too large and due to be split into a hub + section files.

## Problem

`docs/request-handlers.md` is 506 lines long, over the 300-line threshold flagged in #362. It covers 10 H2 topics in one file, making it hard to navigate and to link into precisely.

## Solution

Split the file following the hub-and-sections convention agreed in #362: `docs/request-handlers.md` becomes a hub file (overview + links) at the same path, with its content broken into `docs/request-handlers/<section>.md` files. This file is owned by the `product-dev-extending` agent.

This is a restructuring only: content moves verbatim, apart from heading levels and link targets.

### Scope boundaries

Section files (5 total), under `docs/request-handlers/`:

- `default-proxy.md`: the `DefaultProxyRequestHandler` section, with its options and examples (~185 lines).
- `proxy.md`: the `ProxyRequestHandler` section, with its options and examples (~70 lines).
- `static.md`: the `StaticFileHandler` section, including `Conditional requests` (~105 lines).
- `upstream-failures.md`: the `Upstream failures and timeouts` section, shared by `proxy` and `default_proxy` (~28 lines).
- `custom-handlers.md`: the "Using `class` Instead of `type`" and `Output` sections, combined (~40 lines).

The hub (`docs/request-handlers.md`) keeps the short cross-cutting sections (`Overview`, `Which Handler Should I Use?`, `Middleware Order`, `MissingRequestHandler (404 Fallback)`) and links to each section file, replacing the table of contents. It does not duplicate the section files' content.

As in #363 (PR #370), a section file's main H2 becomes its H1 with the same text, so the anchor is unchanged. `custom-handlers.md` gets a new H1 and keeps its two H2s.

### Links

Grep the repo for every link/anchor into `docs/request-handlers.md` (including `#<anchor>` fragments and absolute `https://github.com/darthjee/tent/blob/main/...` URLs) and point each at the correct section file, or the hub if the content stays there. No compatibility shim: links are updated directly.

Inbound links that must change:

- `docs/guides/tent/request-handlers.md`: `#conditional-requests` → `static.md`
- `docs/guides/tent/middlewares.md`: `#using-class-instead-of-type` → `custom-handlers.md`
- `docs/guides/tent/cache-configuration.md`: `#defaultproxyrequesthandler-default_proxy` → `default-proxy.md`

Inbound links that stay valid, because they target the hub or `#middleware-order`: `docs/README.md`, `AGENTS.md`, `docs/agents/architecture.md`, `docs/creating-middlewares.md`, `docs/guides/tent/request-handlers.md` (`#middleware-order`), `.claude/agents/product-dev-extending.md`.

`docs/guides/tent/request-handlers.md` is a different file with the same name: links to it are out of scope.

Outbound relative links in the moved content (`guides/tent/...`) gain a `../` prefix.

### Ordering

Start this only after PR #370 (#363) is merged. It retargets the two `reference.md` links in the `Output` section to `reference/stray-output.md`, and this issue moves that section, so working in parallel would conflict.

### Out of scope

`docs/agents/plans/315-*/product-dev-extending.md` mentions the file as a historical record and is left unchanged.

## Benefits

- Each handler has its own page, easier to navigate and to link into precisely.
- Keeps developer-facing docs consistent with the hub-and-sections pattern of #362.
