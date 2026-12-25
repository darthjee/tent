# Component specs

Jasmine specs mirroring `dev/frontend/spec/` conventions (confirmed by investigation: `describe`/`it` with `function`, not arrow; `spyOn(global, 'fetch').and.returnValue(...)`; async/await + try/catch/`fail()` for error-path assertions; specs test extracted logic/callbacks, not full DOM renders — no RTL/jsdom harness exists in this repo, and this plan doesn't introduce one).

- `frontend/spec/clients/SetupClient/SetupClientStatus_spec.js` — mirrors `dev/frontend/spec/clients/PersonClient/PersonClientGet_spec.js`'s shape: mocked `fetch` success and failure cases for `status()`.
- `frontend/spec/clients/SetupClient/SetupClientConfigure_spec.js` — success (`200`), and one case per failure status (`400`, `409`, `404`) asserting the thrown `SetupConfigureError`'s `status` and `body` match the mocked response.
- `frontend/spec/lib/analyzeRules_spec.js` — one case per structural problem the pass is meant to catch (from [04](04-analysis-pass-and-edge-cases.md)), confirming it returns the expected warning without mutating the input array; one case confirming a fully-valid rule set returns no warnings.
- `frontend/spec/components/Wizard_spec.js` — the add-rule flow (building a rule, appending it to state, returning to the rule list) and the single-call submission (confirms `client.configure()` is called exactly once with the accumulated `{"rules": [...]}`, not once per rule).
- `frontend/spec/components/ReviewScreen_spec.js` — the zero-rules guard (submit disabled), the `400`/`409`/`404` branches (asserting which one shows the inline error vs. the terminal screen, and that `400` preserves `rules` state while `409`/`404` don't need to), and that analysis-pass warnings render without blocking submission.
- `frontend/spec/components/App_spec.js` — the three `GET /api/setup/status` outcomes: `configured: true` (renders nothing), `configured: false` (renders the wizard), and a fetch failure (renders the inline "Unable to reach Tent" message).

## Files to Change

- `frontend/spec/clients/SetupClient/SetupClientStatus_spec.js` (new)
- `frontend/spec/clients/SetupClient/SetupClientConfigure_spec.js` (new)
- `frontend/spec/lib/analyzeRules_spec.js` (new)
- `frontend/spec/components/Wizard_spec.js` (new)
- `frontend/spec/components/ReviewScreen_spec.js` (new)
- `frontend/spec/components/App_spec.js` (new)
