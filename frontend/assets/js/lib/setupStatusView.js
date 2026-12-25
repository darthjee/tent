/**
 * Resolves which view `App.jsx` should render from the `GET
 * /api/setup/status` query's state, kept in a plain (non-JSX) module so it
 * can be imported directly by Jasmine specs without a JSX transform.
 *
 * @param {Object}  state           - The setup-status query's state.
 * @param {boolean} state.isLoading - Whether the query is still in flight.
 * @param {boolean} state.isError   - Whether the query failed.
 * @param {Object}  [state.data]    - The resolved `{"configured": boolean}` body.
 * @returns {'loading'|'error'|'configured'|'wizard'}
 */
function resolveSetupView({ isLoading, isError, data }) {
  if (isLoading) {
    return 'loading';
  }
  if (isError) {
    return 'error';
  }
  return data?.configured ? 'configured' : 'wizard';
}

export { resolveSetupView };
