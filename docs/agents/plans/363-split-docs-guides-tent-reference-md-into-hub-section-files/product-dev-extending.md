# product-dev-extending Plan: Split docs/guides/tent/reference.md into hub + section files

Main plan: [plan.md](plan.md)

## Shared contracts

This agent produces the old-anchor → new-file mapping in `plan.md`'s "Shared contracts" by creating the 6 section files and rewriting the hub. `architect` relies on that mapping unchanged to retarget the links it owns — do not rename a section file or move content across files once written.

## Implementation Steps

### Step 1 — Create the 6 section files and rewrite the hub

Confirmed section boundaries in the current `docs/guides/tent/reference.md` (555 lines):

| Section | Lines | New file |
| --- | --- | --- |
| Container paths (3–15), Handlers (16–23), Middlewares (24–35), Cache matchers (36–42), Rule matchers (43–51) | 3–51 | `docs/guides/tent/reference/overview.md` |
| Access log (incl. `TENT_ACCESS_LOG_FORMAT`, Safe format, Drop-in overrides, What can still be logged) | 52–123 | `docs/guides/tent/reference/access-log.md` |
| Error log (incl. `TENT_ERROR_LOG_FORMAT`, Safe error format, Error-log overrides) | 124–173 | `docs/guides/tent/reference/error-log.md` |
| Server identity (incl. Restoring the version details, Upstream headers) | 174–226 | `docs/guides/tent/reference/server-identity.md` |
| Stray output (incl. `TENT_OUTPUT_GUARD`, Log lines, Headers already sent, Failed requests + its Failure log lines/Error reporters subsections, What the guard does not cover) | 227–371 | `docs/guides/tent/reference/stray-output.md` |
| PHP error output (incl. Where diagnostics go, Overriding the defaults, Log access and rotation, Source-tarball deployments + its Environment variables subsection, Upgrade note) | 372–554 | `docs/guides/tent/reference/php-error-output.md` |

Move each section's content verbatim into its new file, keeping heading text (and therefore anchor slugs) unchanged — only the file changes, per `plan.md`'s Shared contracts mapping. The `overview.md` file keeps its 5 H2 sections as distinct headings (don't merge them into one).

`reference.md` itself contains internal self-references between these sections (e.g. a link on line 10 to `#access-log`, another to `#where-diagnostics-go`). Retarget every one of these to point at the correct new section file now that the content it links to has moved — check this explicitly; it's easy to miss since these links don't show up in a repo-wide grep for `reference.md`.

Rewrite `docs/guides/tent/reference.md` as the hub: a short overview (what each section covers, one line each) and a link to each of the 6 section files. Keep the trailing "← Back to How to Use darthjee/tent" link (currently line 555) on the hub. Do not duplicate section content in the hub.

### Step 2 — Update inbound links in this agent's own files

Retarget every link below to the new file from `plan.md`'s mapping, keeping the same anchor fragment:

- `docs/request-handlers.md:496` — `[Stray output](guides/tent/reference.md#stray-output)` and `[Failed requests](guides/tent/reference.md#failed-requests)` (same line, both → `stray-output.md`)
- `docs/creating-middlewares.md:427` — `[Stray output](guides/tent/reference.md#stray-output)` → `stray-output.md`
- `docs/creating-middlewares.md:449` — `[Failed requests](guides/tent/reference.md#failed-requests)` → `stray-output.md`
- `docs/guides/tent/extending-tent.md:81` — `[Overriding the defaults](./reference.md#overriding-the-defaults)` → `php-error-output.md`

`docs/guides/tent/README.md:23` links to `reference.md` with no anchor — no change needed (the hub stays at the same path). Optionally reword its one-line blurb to mention the new section files exist, but this is not required.

## Files to Change

- `docs/guides/tent/reference.md` — rewritten as the hub
- `docs/guides/tent/reference/overview.md` — new
- `docs/guides/tent/reference/access-log.md` — new
- `docs/guides/tent/reference/error-log.md` — new
- `docs/guides/tent/reference/server-identity.md` — new
- `docs/guides/tent/reference/stray-output.md` — new
- `docs/guides/tent/reference/php-error-output.md` — new
- `docs/request-handlers.md` — update 2 anchors on line 496
- `docs/creating-middlewares.md` — update anchors on lines 427 and 449
- `docs/guides/tent/extending-tent.md` — update anchor on line 81

## Notes

- Re-grep the repo for `reference.md` before finishing, in case a link was added since this plan was written.
- `docs/README.md` and `docs/guides/README.md` have no reference to `reference.md` — confirmed, no change needed there.
