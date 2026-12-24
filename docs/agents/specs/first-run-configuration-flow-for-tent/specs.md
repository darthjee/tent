# First-run configuration flow for Tent

- **Status:** Drafting
- **Origin:** #406
- **Folded by:** #411

Spec hub for the first-run configuration flow epic (#406): a setup wizard and backend API that guide an operator through Tent's initial configuration when none exists yet, with lock-in protection once setup completes.

## Parts

- [backend-design.md](backend-design.md) — lock detection/backfill, the declarative configuration storage format and its loader, the setup API endpoints, the no-auth access model, and the atomic-write/concurrency handling.
- [frontend-design.md](frontend-design.md) — the setup wizard UX (screens, flow, and how it calls the setup API), built with the project's Vite/React stack.

## Fold map

| Part / section | Destination |
| --- | --- |
| `backend-design.md` | `docs/agents/architecture/first-run-configuration.md` |
| `frontend-design.md` | `docs/agents/architecture/first-run-configuration.md` |
