# frontend Plan: Setup wizard can save rules that only fail after the setup lock is claimed

Main plan: [plan.md](plan.md)

The wizard lives in the root `frontend/` folder, not in `dev/frontend/`.

## Shared contracts

Consume the `400` shapes described in [plan.md](plan.md#shared-contracts). `details` may be absent.
`rule` is zero-based and is shown to the operator as `rule + 1`.

## Steps

- [01 — Render select fields](frontend/01-render-select-fields.md)
- [02 — Block incomplete input](frontend/02-block-incomplete-input.md)
- [03 — Show server errors](frontend/03-show-server-errors.md)

## CI Checks
- `frontend`: `docker compose run --rm --no-deps frontend_setup_build sh -c "npm ci && npm run coverage"` (CI job: `frontend_test`)
- `frontend`: `docker compose run --rm --no-deps frontend_setup_build sh -c "npm ci && npm run lint"` (CI job: `frontend_checks`)
- CI job `wizard_fixture_check`: the two `wizard_rules.json` fixtures must stay identical.

## Notes
- Logic that needs specs goes in plain `.js` modules: Jasmine runs without a JSX transform.
- Do not commit a rewritten `frontend/yarn.lock`; running the containers can modify it.
- The review screen warnings stay as they are.
- The PCRE pattern is not validated in the browser.
