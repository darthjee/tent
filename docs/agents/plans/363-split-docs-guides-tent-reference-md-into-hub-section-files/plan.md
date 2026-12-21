# Plan: Split docs/guides/tent/reference.md into hub + section files

Issue: [363-split-docs-guides-tent-reference-md-into-hub-section-files.md](../../issues/363-split-docs-guides-tent-reference-md-into-hub-section-files.md)

## Overview

Split `docs/guides/tent/reference.md` (555 lines) into a hub file at the same path plus 6 section files under `docs/guides/tent/reference/`, per the hub-and-sections convention agreed in the parent Epic (#362). Every inbound link/anchor into `reference.md`, repo-wide, is retargeted to the correct new file — no compatibility shim.

## Agents involved

- [product-dev-extending](product-dev-extending.md)
- [architect](architect.md)

## Shared contracts

Old anchor → new file (anchor text is unchanged by the split; only the file path changes, since GitHub-flavored-markdown anchors are derived from heading text, not level or file):

| Old anchor on `reference.md` | New file |
| --- | --- |
| `#container-paths`, `#handlers`, `#middlewares`, `#cache-matchers`, `#rule-matchers` | `docs/guides/tent/reference/overview.md` |
| `#access-log`, `#tent_access_log_format`, `#safe-format`, `#drop-in-overrides`, `#what-can-still-be-logged` | `docs/guides/tent/reference/access-log.md` |
| `#error-log`, `#tent_error_log_format`, `#safe-error-format`, `#error-log-overrides` | `docs/guides/tent/reference/error-log.md` |
| `#server-identity`, `#restoring-the-version-details`, `#upstream-headers` | `docs/guides/tent/reference/server-identity.md` |
| `#stray-output`, `#tent_output_guard`, `#log-lines`, `#headers-already-sent`, `#failed-requests`, `#failure-log-lines`, `#error-reporters`, `#what-the-guard-does-not-cover` | `docs/guides/tent/reference/stray-output.md` |
| `#php-error-output`, `#where-diagnostics-go`, `#overriding-the-defaults`, `#log-access-and-rotation`, `#source-tarball-deployments`, `#environment-variables`, `#upgrade-note` | `docs/guides/tent/reference/php-error-output.md` |

`product-dev-extending` produces the 6 new section files and the rewritten hub (its own step 1), which fixes this mapping in place; `architect` consumes it to retarget the root-level and `docs/agents/` links it owns. A link with no anchor (`reference.md`, no `#...`) needs **no change**, since the hub stays at the same path.
