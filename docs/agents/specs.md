# Specs

Permanent index of feature specs under [`docs/agents/specs/`](specs/). A spec is a forward-looking design for work that is still being implemented or decided. Unlike an issue or plan, a spec is not tied to one issue or implementation cycle.

This index remains in the repository even when no active specs exist. It is not a copy of the specs: it gives agents and maintainers a searchable list of active features, with one-line summaries and links to the authoritative spec hubs.

## Writing specs

- A feature spec starts at `docs/agents/specs/<topic>.md`, where `<topic>` is a kebab-case name describing the feature.
- The topic hub summarizes the feature, lists its status and scope, and links to the detailed part files. It may contain the full specification when the feature is small enough.
- A growing spec is split into `docs/agents/specs/<topic>/<part>.md`. The hub remains the entry point and should link to every part.
- A spec may instead start as a topic directory whose entry point is `docs/agents/specs/<topic>/specs.md`, with its parts in the same directory.
- Part files may grow large and be split further using a stable, descriptive subdirectory or filename structure. Do not create a nested hierarchy unless it makes navigation clearer.
- Keep the hub small enough to orient a reader: status, goal, scope, key decisions, open points, and links to details.
- Keep links, filenames, status, and the index entry synchronized. A removed or completed spec must be removed from this index.

## File layout

```text
docs/agents/specs/<topic>.md          # topic hub; may contain the complete small spec
docs/agents/specs/<topic>/specs.md    # topic hub in directory form; its parts sit beside it
docs/agents/specs/<topic>/<part>.md   # detailed part of a larger spec
```

The hub is either `<topic>.md` or `<topic>/specs.md`, and only the hub is listed in the index.

## Lifecycle

1. Add the new topic hub and, only if needed, its initial part files.
2. Add a row here with the spec name, a short summary, and its current status.
3. Update the hub and parts as the design changes while implementation remains in progress.
4. When implementation is complete and the spec is no longer needed as forward-looking guidance, remove the spec entry and the spec files, or preserve an explicit historical decision elsewhere if maintainers require it.

## Pipeline specs

A pipeline spec is created by the issue pipeline and is identified by an `Origin` hub field. It follows the lifecycle below instead of the general one. Standalone specs ignore this section.

### Hub fields

A pipeline hub carries its fields as a bullet list directly under its H1 title, with this exact line syntax:

```markdown
- **Status:** <value>
- **Origin:** #N
- **Folded by:** #N
```

- A hub is a pipeline spec when it declares `- **Origin:** #N`. Any other hub is a standalone spec, keeps whatever status form it uses, and is not rewritten.
- `Origin` and `Folded by` are required on pipeline hubs and absent on standalone hubs.
- `Origin` names the issue the spec came from. `Folded by` names the fold issue. It is required from generation onward, because the first split creates the fold issue, so its number is known when the hub is written.
- `Origin` and `Folded by` take a bare `#N` in the same repository. URLs and cross-repository references (`owner/repo#N`) are invalid.
- The field lines are not a section.

### Fold map

Every pipeline hub carries a `## Fold map` section: a two-column table that says where each piece of the spec goes when the spec is folded.

```markdown
| Part / section | Destination |
| --- | --- |
| hub: Goal, Scope | `drop` |
| `part.md` | `docs/agents/<file>.md` |
| `other.md`: Section, Section | `docs/agents/<file>.md` (note) and `docs/agents/<other>.md` |
| `other.md`: Section | `drop` (reason) |
```

- **Row labels** take three forms: `` `part.md` `` (the whole part), `` `part.md`: Section, Section `` (a part mapped by section), and `hub: Section, Section` (hub sections). When a part is mapped by section, every one of its `##` sections appears in some row. A single-file hub has no `## Parts` and uses only `hub:` rows.
- **Coverage**: every part listed under `## Parts` has a row, and so does every `##` section of the hub except `## Parts` and `## Fold map`. The map itself is never folded.
- **Destination cells** are either `drop`, optionally followed by a parenthesised reason, or one or more backticked paths joined by ` and `, each optionally followed by a parenthesised note. `drop` never appears alongside a path.
- **Paths** start with `docs/agents/` and contain no `..`. A path that does not exist yet is allowed, and the fold creates it.
- The generation issue starts the map, enhancement issues refine it, and the fold only carries it out.

### Lifecycle

A pipeline spec follows the lifecycle of the issue it came from. It is a pipeline artifact, not a permanent document.

| Phase | Actor | Effect on `docs/agents/specs/` |
| --- | --- | --- |
| Split | issue split | Creates the generation and fold issues; the hub does not exist yet |
| Generation issue | implementation agent | Creates the hub and parts, and adds the row to this index |
| Enhancement issues | implementation agent | Refine the spec |
| Implementation issues | planning and fix agents | Read the hub as the technical source of truth |
| Fold issue | implementation agent | Writes the durable content into `docs/agents` per the Fold map, removes the spec files, and removes the spec's row from this index |

The fold issue is the one named by `Folded by`, and the fold ends the lifecycle.

### Status

A pipeline hub's `Status` uses a fixed vocabulary:

- `Drafting`: at least one enhancement issue is open. The generation issue sets it.
- `Ready`: every enhancement issue is closed, so the implementation issues can be created. The enhancement issue that closes last sets it.
- `Implementing`: the implementation issues exist. The issue that creates them sets it.

Rules:

- There is no final status, because the fold removes the spec.
- Status can move backwards: opening a new enhancement issue moves `Ready` or `Implementing` back to `Drafting`.
- The issue that moves the phase updates the hub's `Status` and the Status column of the spec's row in this index, in the same PR.
- A spec can be folded from `Ready` or `Implementing`, never from `Drafting`.
- The index has no kind column: its Status column holds one of these words for pipeline specs and free text for standalone specs.

## Active specs

| Spec | Summary | Status |
| --- | --- | --- |
| [First-run configuration flow for Tent](specs/first-run-configuration-flow-for-tent/specs.md) | Setup wizard and backend API that guide Tent's first-run configuration, with lock-in protection once set. | Drafting |
