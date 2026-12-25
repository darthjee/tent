# Scaffold the app

Create the new top-level `frontend/` directory, sibling to `dev/frontend/` and `source/`, mirroring `dev/frontend/`'s Vite/React/Jasmine setup exactly, minus the pieces the wizard doesn't need.

Relies on: [frontend-design.md § Stack and location](../../../specs/first-run-configuration-flow-for-tent/frontend-design.md#stack-and-location).

- `frontend/package.json`: same `scripts` block as `dev/frontend/package.json` (`build`, `server`, `test`, `coverage`, `lint`, `lint_fix`, `lint_report`, `report`), same embedded `jasmine`/`c8` config blocks. Dependencies: `react`, `react-dom`, `react-bootstrap`, `bootstrap`, `@tanstack/react-query` (versions pinned the same as `dev/frontend/package.json`). Dev dependencies: the same Vite/ESLint-flat-config/Jasmine/c8 set `dev/frontend/package.json` already pins (`vite`, `@vitejs/plugin-react`, `babel-plugin-react-compiler`, `eslint` + its plugin set, `jasmine`, `c8`). Omit `react-router-dom`, `date-fns`, `jscpd` (no router, no dates, and `report`/`jscpd` can stay if desired for parity, but are optional).
- `frontend/vite.config.js`: same shape as `dev/frontend/vite.config.js` (`defineConfig`, dev server host `0.0.0.0`, `@vitejs/plugin-react` with `babel-plugin-react-compiler`).
- `frontend/eslint.config.mjs`: copy `dev/frontend/eslint.config.mjs` verbatim (flat config; the legacy `.eslintrc*` files in `dev/frontend/` are stale leftovers — do not copy those).
- `frontend/index.html`: root `index.html` loading `/assets/js/main.jsx`, same as `dev/frontend/index.html`.
- `frontend/assets/js/main.jsx`: entry point — `createRoot` + `QueryClientProvider` wrapping a top-level `<App />`, importing Bootstrap's CSS/JS, same shape as `dev/frontend/assets/js/main.jsx`.
- `frontend/assets/js/components/App.jsx`: the wizard shell (see [03](03-wizard-screens.md)).

## Files to Change

- `frontend/package.json` (new)
- `frontend/vite.config.js` (new)
- `frontend/eslint.config.mjs` (new)
- `frontend/index.html` (new)
- `frontend/assets/js/main.jsx` (new)
