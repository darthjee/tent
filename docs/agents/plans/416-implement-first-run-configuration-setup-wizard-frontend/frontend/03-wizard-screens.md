# Wizard screens

Relies on: [frontend-design.md § When the wizard shows](../../../specs/first-run-configuration-flow-for-tent/frontend-design.md#when-the-wizard-shows), [§ Screens and flow](../../../specs/first-run-configuration-flow-for-tent/frontend-design.md#screens-and-flow) and [§ Single-call submission](../../../specs/first-run-configuration-flow-for-tent/frontend-design.md#single-call-submission).

**`App.jsx`** — the shell. Runs `useQuery(['setup-status'], () => client.status())` once on mount, no `refetchOnMount`/`refetchInterval`/polling. While loading, render nothing (or a minimal spinner — the spec doesn't require one). Once resolved:
- `{"configured": true}` → render nothing (an empty fragment): the setup-only rules are no longer registered server-side anyway, so this state is only reachable in the brief window before a stale client reloads.
- `{"configured": false}` → render `<Wizard />`.
- query error → render the inline "Unable to reach Tent" error state (no retry), see [04](04-analysis-pass-and-edge-cases.md).

**`Wizard.jsx`** — holds the single in-memory state object `{"rules": [...]}` (`useState`, never written to `localStorage`/`sessionStorage`) and a `step` index (`'add-rule' | 'review' | 'already-configured'`). No router: step transitions are plain `setStep(...)` calls.

**`RuleForm.jsx`** (the "Add rule" step) — one form that appends an entry to `rules`:
- **Handler**: a toggle between `proxy` (`{"handler": {"type": "proxy", "host": "..."}}`) and `static` (`{"handler": {"type": "static", "location": "..."}}`).
- **Matchers**: a repeatable sub-list, each with `method`, `uri`, `type` (`exact` | `begins_with` | whatever match types the spec/`Configuration::buildRule()` already accepts — confirm the exact set against `source/source/lib/Models/Matchers/` at implementation time, since the issue's "What to do" only names `method`/`URI`/`match type` generically).
- **Middlewares**: a repeatable sub-list, each picked from the eight built-in types named in the issue (`FileCacheMiddleware`, `CacheStalenessMiddleware`, `CacheCleanupMiddleware`, `SetHeadersMiddleware`, `RenameHeaderMiddleware`, `SetPathMiddleware`, `FilterQueryParamsMiddleware`, `RedirectMiddleware`), each with its own small field set (confirm each middleware's required/optional params against its PHP class at implementation time — the issue and spec name the *types* but not their individual field shapes). No "custom class" option is ever exposed.
- Submitting the form appends the built rule object to `rules` and returns to a rule-list view (so the operator can add another, edit, or proceed to review). Editing/removing an already-added rule is in scope (needed for the analysis pass in [04](04-analysis-pass-and-edge-cases.md) to be actionable — a warning the operator can't act on would be pointless).

**`ReviewScreen.jsx`** — shows the built `{"rules": [...]}` (e.g. pretty-printed, or a structured per-rule summary — implementer's choice, the spec doesn't mandate a format), runs the analysis pass from [04](04-analysis-pass-and-edge-cases.md), and submits via `useMutation(() => client.configure({rules}))` when the operator confirms. On success, nothing further is needed — the setup-only rules disappear server-side and a subsequent load of the real site takes over.

## Files to Change

- `frontend/assets/js/components/App.jsx` (new)
- `frontend/assets/js/components/Wizard.jsx` (new)
- `frontend/assets/js/components/RuleForm.jsx` (new)
- `frontend/assets/js/components/ReviewScreen.jsx` (new)
