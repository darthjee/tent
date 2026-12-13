# Plan: Move the integration guide to docs/guides/README.md so docs/guides/ is self-contained

Issue: [359-move-the-integration-guide-to-docs-guides-readme-md-so-docs-guides-is-self-contained.md](../../issues/359-move-the-integration-guide-to-docs-guides-readme-md-so-docs-guides-is-self-contained.md)

## Overview

Rename `docs/guides/how-to-use-tent.md` to `docs/guides/README.md` so it is the folder's entry point. Make every link inside `docs/guides/` resolve within the folder, or use an absolute GitHub URL, so the folder can be copied into other projects as-is. Then update every reference to the old path across the repo, including the release script that rewrites the guide's **Minimum version** line.

## Agents involved

- [product-dev-extending](product-dev-extending.md): the move and every link inside `docs/`
- [infra](infra.md): `scripts/bump_version.sh`

Root-level and agent-config files are outside both specialists' scope. The architect handles them directly. See [Architect (root-level) work](#architect-root-level-work).

## Shared contracts

- New guide path: `docs/guides/README.md`. The old path `docs/guides/how-to-use-tent.md` no longer exists, and no stub file is left there.
- The new file keeps its line `**Minimum version:** [X.Y.Z](https://github.com/darthjee/tent/releases/tag/X.Y.Z)` unchanged, because `scripts/bump_version.sh`'s `sed` pattern depends on it.
- Absolute URL for the new path: `https://github.com/darthjee/tent/blob/main/docs/guides/README.md`

## Architect (root-level) work

- `README.md` (line 19): change the link target to `docs/guides/README.md`.
- `DOCKERHUB_DESCRIPTION.md` (line 182): change the URL to `https://github.com/darthjee/tent/blob/main/docs/guides/README.md`.
- `.claude/agents/product-dev-extending.md` (line 14): change the scope entry to `docs/guides/README.md`. Also list `docs/guides/tent/` (`docs/guides/tent/*.md` — the topic pages of the integration guide), which the agent already edits in practice.

## Final verification

- `grep -rn "how-to-use-tent" . --exclude-dir=.git` returns nothing, except in `docs/agents/issues/` and `docs/agents/plans/`, which describe this change.
- `grep -rnE "\]\(\.\./\.\./" docs/guides` returns nothing.

## Notes

- There is no CI job that checks markdown or links, so verification is manual (the greps above, plus a relative-link check).
