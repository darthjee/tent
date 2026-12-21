# Issue: Split docs/agents/architecture.md into hub + section files

## Description

Part of Epic #362. The same split was already done for `docs/guides/tent/reference.md` in #363, which is the precedent to follow for the hub's shape: a one-line intro, then one bullet per section file with a short description of what it covers.

## Problem

`docs/agents/architecture.md` is 422 lines long, over the 300-line threshold set in #362.

## Expected Behavior

- `docs/agents/architecture.md` is a hub that links to every section file, and no resulting file exceeds 300 lines.
- Each section file has a title and a link back to the hub.
- Every relative link and anchor in the hub, the section files and the files that link to them resolves to an existing file and heading.
- No content is lost: comparing the old file with the hub and section files combined shows only the differences allowed under Scope.

## Solution

Turn `docs/agents/architecture.md` into a hub (overview + links) at the same path, and move its content into section files under `docs/agents/architecture/`:

| Section file | Content moved from `architecture.md` | Approx. lines |
|---|---|---|
| `source-layout.md` | Source Layout | 55 |
| `request-lifecycle.md` | Entry-point lifecycle, `OutputGuard` (including failure handling), `ServerErrorResponder`, `ResponseSender` | 82 |
| `routing.md` | `Configuration`, `RequestProcessor`, `Rule`, Handlers, Middlewares, Matchers, Configuration Rules Pattern | 97 |
| `content-and-support.md` | Content, HTTP Client, Utils, Validators, Exceptions, Class Loading (`loader.php`) | 56 |
| `logging.md` | Logger, debug log messages, Apache access log, Apache error log, PHP error output, server identity | 87 |
| `dev-apps.md` | Dev API, Dev Frontend | 24 |

Testing Conventions and Key Files stay in the hub: they are short and apply to the whole project.

Files are grouped by topic rather than one per component, because most components have only a few lines and would produce many tiny files.

This file is owned by the `architect` agent.

### Scope

In scope:
- Moving the content and creating the hub.
- Fixing the links into, out of and within the moved content.

Out of scope:
- Rewriting, correcting or updating the content. The text moves verbatim, except for links, heading levels, and each section file's title and optional short intro. Stale content found on the way gets its own issue.
- Renaming headings. Keeping their text keeps the anchor fragments unchanged, so only the file part of each link changes.
- Splitting `docs/agents/dev-app.md` (#367).

### Links

No compatibility shim: links are updated directly. Re-grep before editing, including for absolute `https://github.com/darthjee/tent/blob/main/...` URLs (none point to this file as of this writing).

**Inbound links that must change** (they use anchors):

| File | Anchor | New target |
|---|---|---|
| `docs/agents/dev-app.md` (two links) | `#outputguard-...` | `architecture/request-lifecycle.md` |
| `docs/agents/dev-app.md` | `#responsesender-...` | `architecture/request-lifecycle.md` |
| `docs/agents/flow.md` | `#key-components` | `architecture/request-lifecycle.md` (it refers to `TENT_OUTPUT_GUARD`; the `Key Components` heading goes away) |

**Inbound references that stay valid** (they point to the hub path): `AGENTS.md`, `.claude/agents/architect.md`, and the plan for #315. The plan is a historical record, so leave it as is.

**Links inside the moved content:**
- Relative links need one more `../`, since the files are one folder deeper (e.g. `../request-handlers.md` → `../../request-handlers.md`, `dev-app.md#...` → `../dev-app.md#...`).
- Same-page anchors must name the new file when their target lands in another one (e.g. the `#outputguard-...` and `#key-components` links in the logging content → `request-lifecycle.md`).

**Overlap with #367:** `dev-app.md` and this file link to each other. The two issues can be done in any order, but whichever merges second must re-grep and fix the links between them.
