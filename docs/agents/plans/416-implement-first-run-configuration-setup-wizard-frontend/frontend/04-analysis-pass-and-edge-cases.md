# Analysis pass and edge cases

Relies on: [issue § Edge cases](../../../issues/416-implement-first-run-configuration-setup-wizard-frontend.md) (the enhancement dialogue settled these; no spec section covers them, since they go beyond `frontend-design.md`).

**Client-side analysis pass (not a fixer)**, in `ReviewScreen.jsx`: before enabling the submit button, run a pure function (e.g. `frontend/assets/js/lib/analyzeRules.js`) over the in-memory `rules` array that returns a list of `{ruleIndex, message}` warnings for missing/malformed required fields per the selected handler/matcher/middleware type (e.g. a `proxy` handler with no `host`, a matcher with no `method`, a `RenameHeaderMiddleware` missing its from/to field names). Render each warning next to its rule. Submission stays enabled even with warnings present (they're advisory, not a hard block — only the zero-rules guard below actually disables submit); the wizard never auto-corrects anything the pass finds. Scoped shallow and per-rule only — no cross-rule/matcher-ordering conflict detection (explicitly out of scope, see the issue).

**Zero rules** — disable the review screen's submit control while `rules.length === 0`.

**`GET /api/setup/status` fails** (network error, or `client.status()`'s thrown `Error`) — `App.jsx` renders a minimal inline message ("Unable to reach Tent") with no automatic retry and no retry button; reloading the page is the only way forward.

**`POST /api/setup/configure` responses**, branching on `SetupConfigureError.status` (from [02](02-setup-client.md)) in `ReviewScreen.jsx`'s mutation `onError`:
- `400` (`invalid_configuration`) — show the backend's `body.error`/message inline on the review screen; keep `rules` state intact; let the operator go back to `RuleForm`/the rule list to fix the offending rule and resubmit. No terminal screen.
- `409` (`already_configured`) or `404` — both switch `Wizard.jsx`'s `step` to `'already-configured'`, rendering the terminal "Tent has already been configured" screen, no retry affordance.

## Files to Change

- `frontend/assets/js/lib/analyzeRules.js` (new)
- `frontend/assets/js/components/App.jsx` (edit — status-failure branch, from [03](03-wizard-screens.md))
- `frontend/assets/js/components/ReviewScreen.jsx` (edit — analysis pass, zero-rules guard, `400`/`409`/`404` branches, from [03](03-wizard-screens.md))
- `frontend/assets/js/components/AlreadyConfiguredScreen.jsx` (new — the terminal screen)
