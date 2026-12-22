# Product Dev Extending Plan: Split docs/guides/tent/cache-configuration.md into hub + section files

Main plan: [plan.md](plan.md)

## Context

`docs/guides/tent/cache-configuration.md` is 310 lines with eleven `##` headings and no intro text before the first one. It is the last of the seven files in Epic #362. Two precedents apply:

- **#363** (`docs/guides/tent/reference.md`) — the hub's shape: a one-line intro, then one bullet per section file with a short description of what it covers. Its section files use a new `#` title with the original `##` headings kept at `##`.
- **#368** (`docs/guides/tent/middlewares.md`) — split the sibling file in the same folder, and already retargeted the links that pointed from `cache-configuration.md` into `middlewares.md`, so those outbound links are correct as they stand apart from the extra `../`.

Anchor fragments stay valid throughout because no heading text changes: GitHub derives an anchor from the heading text, not its level, so promoting a lone `##` to the file's `#` title keeps the same fragment.

## Steps

- [01 — Create the section files](product-dev-extending/01-create-section-files.md)
- [02 — Rewrite the hub](product-dev-extending/02-rewrite-hub.md)
- [03 — Retarget the inbound links](product-dev-extending/03-retarget-inbound-links.md)
- [04 — Widen the agent scope](product-dev-extending/04-widen-agent-scope.md)

## Notes

- No CI job covers `docs/`: the CircleCI jobs are `unit_test`/`checks` (`source/`), `dev_api_*` and `dev_frontend_*`. Verification is a manual re-grep plus checking each link target file and heading exists. There is no `## CI Checks` section for that reason.
- The content moves verbatim. The only edits allowed are link paths, heading levels, each section file's `#` title and optional one-line intro, and the back-link. Stale content noticed on the way gets its own issue rather than a fix here.
- `docs/agents/plans/306-.../tent/04-documentation.md` and `docs/agents/plans/310-.../product-dev-extending.md` reference `cache-configuration.md`. They are historical records and stay untouched, the same way #365 and #368 left theirs.
- Step 01 and step 02 both have to agree on the six file names, so run them in order; step 03 depends on both, and step 04 is independent of all three.
