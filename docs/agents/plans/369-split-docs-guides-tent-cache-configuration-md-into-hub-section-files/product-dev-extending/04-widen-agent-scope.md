# Widen the agent scope

`.claude/agents/product-dev-extending.md` lists `docs/guides/tent/*.md` as its scope, which does not match files in the section folders under it. #365 added a line for `docs/creating-middlewares/*.md` when it created that folder, but #363 and #368 created `docs/guides/tent/reference/` and `docs/guides/tent/middlewares/` without one, so three folders are currently outside the documented scope.

Close the gap for all three at once rather than adding a line per folder: replace the `docs/guides/tent/*.md` entry in the "Your scope" list with one that covers the topic pages and their section folders, so `reference/`, `middlewares/` and the new `cache-configuration/` are all in scope. Keep the entry's existing comment style (path, em dash, short description) and leave the rest of the list, including the `docs/creating-middlewares/*.md` line, as it is.

The `Do NOT touch docs/agents/, AGENTS.md, CLAUDE.md, or root-level files` line at the end of the section is unaffected.

## Files to Change

- `.claude/agents/product-dev-extending.md` — the `docs/guides/tent/*.md` scope entry now also covers the section folders beneath it.
