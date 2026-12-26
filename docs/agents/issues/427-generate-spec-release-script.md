**Spec hub:** [docs/agents/specs/release-script/specs.md](docs/agents/specs/release-script/specs.md)

## Context

Tent's release is manual. #426 adds a release script that takes `main` to a pushed tag. Its issue body holds the agreed design (command line, flow, CI waiting, structure, resume, testing) and is the starting material.

This issue generates the spec for #426. The spec hub is the path in this issue's `**Spec hub:**` pointer.

## What to do

### Hub

Create the hub at the pointer path, with these fields as a bullet list directly under its H1:

```markdown
- **Status:** Drafting
- **Origin:** #426
- **Folded by:** #431
```

`#431` is the sub-issue of #426 that carries the fold type label.

The hub has the sections `## Goal`, `## Scope` (in and out), `## Decisions`, `## Parts` and `## Fold map`.

### Parts

List them under `## Parts`:

- `release-flow.md`: command line, preflight, branch, bump, PR, merge, tag, script structure.
- `ci-and-recovery.md`: waiting for CI, exit codes, stopping and resuming.
- `testing-and-repo-changes.md`: stubbed tests, Compose service and CircleCI job, changes to `bump_version.sh`, `.gitignore` and the tag filters, runbook and `AGENTS.md`.

### Depth

- Carry over every decision of #426 into the part that owns it. The spec must stand on its own: a reader needs neither #426 nor the Pidgey repository to implement it, and it holds no paths from anyone's machine.
- Check each statement about the current repository (`scripts/bump_version.sh`, `.circleci/config.yml`, `.gitignore`, `docker-compose.yml`) against the code. Where #426 and the code disagree, write what the code does and say so.
- Do not refine the design here: that belongs to #428 (release flow, CI waiting, recovery) and #429 (testing and repository changes). Anything #426 leaves open goes in an `## Open points` section at the end of the part that owns it. Known ones:
  - `ci-and-recovery.md`: which check runs and commit statuses CircleCI reports on a PR head, compared with `main`.
  - `testing-and-repo-changes.md`: which image the new Compose service and CircleCI job use, and which agent owns each file.

### Fold map

Start it with these rows. Later issues may refine them.

| Part / section | Destination |
| --- | --- |
| hub: Goal, Scope, Decisions | `drop` (covered by the parts) |
| `release-flow.md` | `docs/agents/releasing.md` (usage) and `docs/agents/architecture/release-script.md` (internals) |
| `ci-and-recovery.md` | `docs/agents/releasing.md` (exit codes, recovery) and `docs/agents/architecture/release-script.md` (CI waiting) |
| `testing-and-repo-changes.md` | `docs/agents/architecture/release-script.md` |

`docs/agents/releasing.md` is the release runbook that #426 asks the implementation to write.

### Index

Add the hub's row to `docs/agents/specs.md`, with `Drafting` in the Status column.

## Out of scope

- Any code, CI or Compose change.
- The runbook and the `AGENTS.md` changes: they come with the implementation.

## Acceptance criteria

- The hub exists at the pointer path and every part it lists exists.
- The hub carries the three fields above and the five sections.
- The `## Fold map` covers every part and every hub section except `## Parts` and `## Fold map`.
- Every decision of #426 appears in one of the parts, and open points are listed as such.
- `docs/agents/specs.md` has the row for the hub.
- Relative links in the new files resolve.

## Dependencies

None.
