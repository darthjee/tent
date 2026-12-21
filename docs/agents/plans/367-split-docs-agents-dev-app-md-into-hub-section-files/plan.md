# Plan: Split docs/agents/dev-app.md into hub + section files

Issue: [367-split-docs-agents-dev-app-md-into-hub-section-files.md](../../issues/367-split-docs-agents-dev-app-md-into-hub-section-files.md)

## Overview
Turn `docs/agents/dev-app.md` (414 lines) into a hub with six section files under `docs/agents/dev-app/`, and repoint every link. Documentation only, owned by `architect`.

## Context
Part of Epic #362, which sets the hub-and-sections convention. `docs/agents/architecture.md` was already split the same way (#366) and is a model for the hub's shape: a title, a short intro and one bullet per section.

## Implementation Steps

### Step 1 — Create the section files and the hub
Move the content as is, without rewording. In each section file, promote headings so that the section heading becomes the `#` title and its subheadings shift by the same amount. Heading texts stay unchanged, so their anchors do too.

| New file (under `docs/agents/dev-app/`) | Source section |
|---|---|
| `backend.md` | "Backend (`dev/api/`)" |
| `frontend.md` | "Frontend (`dev/frontend/`)" |
| `testing.md` | "Testing": "Backend — PHPUnit" and "Frontend — Jasmine" |
| `end-to-end-harness.md` | "End-to-end harness (production image)" and all its subsections, as one file |
| `ci.md` | "CI (CircleCI)" |
| `docker-compose.md` | "Docker Compose services" |

Drop the `---` separators left at section boundaries. Rewrite `dev-app.md` to keep the title, the intro and the "Overview" section, followed by one bullet with a short description per section file.

Adjust the links inside the moved content:
- `end-to-end-harness.md`: `architecture/request-lifecycle.md#...` becomes `../architecture/request-lifecycle.md#...` (three lines). The in-page anchors (`#failure-paths`, `#partial-responses`, `#header-comparison`) stay as they are.
- `ci.md` and `docker-compose.md`: `#end-to-end-harness-production-image` becomes `end-to-end-harness.md`.

### Step 2 — Repoint inbound links
Point each harness reference at the new file, `dev-app/end-to-end-harness.md`, with the relative prefix each location needs. The anchor can be dropped, since the heading is now the file's title.

Re-run `git grep -n 'dev-app'` afterwards, then check that every relative link and anchor in the touched files resolves, and that each new file and the hub are under 300 lines.

## Files to Change
- `docs/agents/dev-app.md` — reduced to the hub.
- `docs/agents/dev-app/{backend,frontend,testing,end-to-end-harness,ci,docker-compose}.md` — new section files.
- `AGENTS.md` — the "End-to-end harness" link; the table row stays on the hub.
- `.claude/agents/harness.md` — the harness link.
- `docs/agents/architecture/logging.md` — two harness links (`../dev-app/end-to-end-harness.md`).
- `docs/agents/folder-structure.md` — the harness link.
- `harness/run.sh` — the path in the header comment.

## Notes
- The issue lists `docs/agents/architecture.md` as an inbound reference. Since #366 was merged, those two links live in `docs/agents/architecture/logging.md`.
- `.claude/agents/architect.md` links to the hub without an anchor and needs no change.
- `harness/` belongs to the `harness` agent; the edit there is comment-only and is made with the rest of the link updates.
- The issue file and this plan mention `dev-app` themselves and are left as they are.
