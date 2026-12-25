# Frontend Plan: Implement first-run configuration: setup wizard frontend

Main plan: [plan.md](plan.md)

## Shared contracts

Produces the built asset layout `infra` ships and `tent` serves (`frontend/dist/`: root `index.html` + Vite `assets/`), and calls the already-implemented backend endpoints (`GET /api/setup/status`, `POST /api/setup/configure`). See [plan.md](plan.md#shared-contracts) for the full contract.

Spec: [First-run configuration flow for Tent](docs/agents/specs/first-run-configuration-flow-for-tent/specs.md)
Spec revision: `sha256:066c4f5d95e92ff1fda6a2a2171c1b72082b1b807f5537369b6a21ee3c4b86d7`
The spec wins on technical detail; the issue on scope.

## Steps

- [01 — Scaffold the app](frontend/01-scaffold-the-app.md)
- [02 — SetupClient](frontend/02-setup-client.md)
- [03 — Wizard screens](frontend/03-wizard-screens.md)
- [04 — Analysis pass and edge cases](frontend/04-analysis-pass-and-edge-cases.md)
- [05 — Component specs](frontend/05-component-specs.md)

## CI Checks

- `frontend` (new): `docker compose run --rm frontend_dev npm run coverage` / `npm run lint` once `infra.md` Step 3 adds the matching CircleCI jobs.

## Notes

- Mirror `dev/frontend/`'s conventions throughout (confirmed by direct investigation of that directory): flat ESLint config (`eslint.config.mjs`, not legacy `.eslintrc*`), Jasmine spec glob `**/*[sS]pec.js` run through `c8`, component specs that test extracted logic/callbacks rather than full DOM renders (no React Testing Library/jsdom harness exists in this repo — don't introduce one; keep specs logic-only, same as `dev/frontend/spec/components/UploadPersonPhotoPage_spec.js`).
- No `useQuery`/`useMutation` usage exists yet anywhere in this codebase to copy from — `dev/frontend`'s `PersonList.jsx` still uses raw `useEffect` + manual loading/error state. This wizard is the first real `@tanstack/react-query` usage; follow the library's own documented patterns, not a local precedent.
- `frontend/package.json` needs only `react`, `react-dom`, `react-bootstrap`, `bootstrap`, `@tanstack/react-query` as runtime deps (no `react-router-dom`, `date-fns`, `jscpd` — the wizard has no router and no date fields) and the same Vite/ESLint/Jasmine/c8 devDeps `dev/frontend/package.json` already pins.
