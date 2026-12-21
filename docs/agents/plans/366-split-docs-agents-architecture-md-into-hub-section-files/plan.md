# Plan: Split docs/agents/architecture.md into hub + section files

Issue: [366-split-docs-agents-architecture-md-into-hub-section-files.md](../../issues/366-split-docs-agents-architecture-md-into-hub-section-files.md)

## Overview

Turn `docs/agents/architecture.md` into a hub at the same path and move its content verbatim into six section files under `docs/agents/architecture/`, then fix every link into, out of and within the moved content.

## Context

Part of Epic #362. The finished split of `docs/guides/tent/reference.md` (#363) is the precedent for the hub's shape. All the files to change belong to the `architect` agent, so there is no split across specialists. Only documentation changes.

## Implementation Steps

### Step 1 — Create the section files and the hub

Move the content by line range. The ranges refer to `architecture.md` as of commit `586ded8` (422 lines); if the file has changed since, use the headings instead.

| New file (`docs/agents/architecture/`) | H1 title | Source lines | Content |
|---|---|---|---|
| `source-layout.md` | Source Layout | 3–56 | Source Layout |
| `request-lifecycle.md` | Request Lifecycle | 59–140 | Entry-point lifecycle, `OutputGuard`, `ServerErrorResponder`, `ResponseSender` |
| `routing.md` | Routing | 141–195, then 328–369 | `Configuration`, `RequestProcessor`, `Rule`, Handlers, Middlewares, Matchers, Configuration Rules Pattern |
| `content-and-support.md` | Content and Support Classes | 196–240, then 370–380 | Content, HTTP Client, Utils, Validators, Exceptions, Class Loading |
| `logging.md` | Logging | 241–327 | Logger, debug log messages, Apache access log, Apache error log, PHP error output, Server identity |
| `dev-apps.md` | Dev Applications | 381–404 | Dev API, Dev Frontend |

Rules for the move:
- Keep the text verbatim and the headings' wording unchanged, so the anchors stay the same. Do not correct stale content; open a separate issue for it.
- Promote heading levels so each file has one H1 and its sections start at H2 (`###` → `##`, `####` → `###`). Sections that are already H2 stay H2. In `source-layout.md` the original heading becomes the H1.
- Do not touch lines starting with `#` inside fenced code blocks.
- Drop the `---` separators left at the start or end of a moved range.
- End each file with `[← Back to Architecture](../architecture.md)`.

Then reduce `architecture.md` to the hub: the H1, a one-line intro, one bullet per section file (`[Title](architecture/<file>.md) — what it covers`), followed by the unchanged `## Testing Conventions` and `## Key Files` sections (lines 405–422). The `## Key Components` heading goes away.

### Step 2 — Fix the links and verify

**Inside the moved files** (line numbers from the original file):

| Original line | Now in | Change |
|---|---|---|
| 74 | `request-lifecycle.md` | None: `#servererrorresponder-...` is still in the same file |
| 164 | `routing.md` | `../request-handlers.md` → `../../request-handlers.md` |
| 179 | `routing.md` | `../creating-middlewares.md` → `../../creating-middlewares.md` |
| 194 | `routing.md` | `../adding-request-matchers.md` → `../../adding-request-matchers.md` |
| 251 | `logging.md` | `[Key Components](#key-components)` → link to `OutputGuard` in `request-lifecycle.md`, with matching link text |
| 275, 285, 309, 324 | `logging.md` | `../guides/tent/...` → `../../guides/tent/...` |
| 291 | `logging.md` | None: `#server-identity` and `#apache-error-log` are still in the same file |
| 305, 322 | `logging.md` | `dev-app.md#...` → `../dev-app.md#...` |
| 307 | `logging.md` | `#outputguard-...` → `request-lifecycle.md#outputguard-...` |

**From other files:**
- `docs/agents/dev-app.md`, lines 171 and 227 (`#outputguard-...`) and line 181 (`#responsesender-...`): `architecture.md#...` → `architecture/request-lifecycle.md#...`.
- `docs/agents/flow.md`, line 28: `[architecture.md](architecture.md#key-components)` → the `OutputGuard` heading in `architecture/request-lifecycle.md`, with matching link text.
- `AGENTS.md`, `.claude/agents/architect.md` and the plan for #315 need no change.

Re-grep the repo for `architecture.md` first, in case references were added since, including absolute `https://github.com/darthjee/tent/blob/main/...` URLs. If #367 has already been merged, the `dev-app.md` links have moved into its section files: adjust the paths on both sides.

**Verify:**
1. **No lost content:** compare the old and new lines, ignoring heading levels. Only the changed link lines, the `Key Components` heading and `---` separators may be printed:

   ```bash
   comm -23 \
     <(git show origin/main:docs/agents/architecture.md | sed 's/^#* *//' | sort -u) \
     <(cat docs/agents/architecture.md docs/agents/architecture/*.md | sed 's/^#* *//' | sort -u)
   ```

2. **Links:** for the hub, the section files, `dev-app.md` and `flow.md`, check that every relative link points to an existing file and that every fragment matches a heading's GitHub slug in that file. Use a throwaway script; do not commit it.
3. **Size:** `wc -l docs/agents/architecture.md docs/agents/architecture/*.md` shows no file above 300 lines.

## Files to Change

- `docs/agents/architecture.md` — becomes the hub
- `docs/agents/architecture/source-layout.md` — new
- `docs/agents/architecture/request-lifecycle.md` — new
- `docs/agents/architecture/routing.md` — new
- `docs/agents/architecture/content-and-support.md` — new
- `docs/agents/architecture/logging.md` — new
- `docs/agents/architecture/dev-apps.md` — new
- `docs/agents/dev-app.md` — three inbound links
- `docs/agents/flow.md` — one inbound link

## Notes

- No CI job checks the documentation, so the checks in Step 2 are the only safety net.
- `flow.md` also describes the request lifecycle. Merging the two is out of scope.
