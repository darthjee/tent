# Issue: Fix setup wizard: saved middlewares use `type` instead of `class` and break their rules

## Description
The setup wizard (`frontend/`, #416) builds the `rules` array that `POST /api/setup/configure` saves to `configuration.json`. The wizard is not part of any release yet (latest tag: `1.5.0`).

## Problem
`buildMiddleware` in `frontend/assets/js/components/ruleBuilder.js` emits `{"type": "SetPathMiddleware", ...}`, but `Tent\Middlewares\Middleware::build()` reads `class`. No code translates one into the other.

Any rule created by the wizard with a middleware is accepted and saved, and then fails when its handler is built (`Undefined array key "class"`, followed by `Class name must be a valid object or a string`). By then the setup lock is claimed, so the operator cannot redo the setup from the wizard.

The same function has a second, silent defect. A blank optional list is written as `[]`, and for `CacheCleanupMiddleware` `"clear": []` is not the same as an absent `clear`: it replaces the default targets with none. Once `class` is fixed, a rule added with the field left blank would clean nothing.

The existing specs do not load the wizard's output into the backend.

## Expected Behavior
- Every rule the wizard creates, with any exposed middleware, loads and builds in the backend.
- A blank optional field behaves as if it were absent, so the backend default applies.
- Editing a rule and reviewing it work as they do today.

## Solution
### Wizard output

- `buildMiddleware` emits `class` with the fully qualified name (for example `Tent\Middlewares\SetPathMiddleware`).
- Optional fields left blank are omitted, so the backend defaults apply (`clear`, `params`).
- The form state keeps the short name (`{type, values}`); only the built configuration uses `class`.
- Every reader of a built middleware follows: `middlewareToFormValues` (edit round-trip) and `analyzeRules` (review screen) derive the short name from `class`. Warning messages keep showing the short name, and an unknown class is still reported as unknown.

`configuration.json` keeps the exact `Configuration::buildRule()` shape, so the backend does not change. Rejected alternatives: accepting `type` in the backend, or resolving short class names there. Both would add a second format only to fit the wizard.

### Tests

The CI jobs for `source/` and `frontend/` each delete the other folder, so the contract is checked with a fixture kept on both sides:

- A frontend spec builds one rule per entry of `MIDDLEWARE_TYPES` and compares the result with a fixture in `frontend/spec/`. It fails when an exposed middleware is missing from the fixture.
- A PHPUnit test loads an identical fixture in `source/tests/` through `ConfigurationLoader` and builds every rule's handler and middlewares.
- A small CircleCI job fails when the two fixtures differ, and releases require it.
- Frontend specs also cover blank optional fields, the edit round-trip and the review analysis.

### Existing installs

No automatic migration, as no released version has the wizard. For an install built from `main`, edit `configuration.json`:

- replace each middleware's `"type": "X"` with `"class": "Tent\\Middlewares\\X"`;
- remove `"clear": []` from `CacheCleanupMiddleware` entries.

### Out of scope

- Backend changes, including server-side validation of middlewares.
- Missing required fields and the `mode` field of `FilterQueryParamsMiddleware`, which can also produce a rule that fails after the lock is claimed. Tracked in #422.

Blocks #411 (the fold must document the fixed shape).
