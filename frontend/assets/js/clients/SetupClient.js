/**
 * Error raised when `SetupClient#configure` receives a non-ok response.
 *
 * Preserves the HTTP status and parsed body so callers can branch on the
 * specific lock-race outcome (`400`/`409`/`404`) rather than treating every
 * failure the same way.
 */
class SetupConfigureError extends Error {
  constructor(status, body) {
    super(body?.error || 'Failed to submit configuration');
    this.status = status;
    this.body = body;
  }
}

class SetupClient {
  /**
   * Fetches whether Tent has already been configured.
   *
   * @returns {Promise<Object>} Resolves with `{configured: boolean}`.
   * @throws {Error} If the request fails.
   */
  async status() {
    const response = await fetch('/api/setup/status');
    if (!response.ok) {
      throw new Error('Failed to fetch setup status');
    }
    return response.json();
  }

  /**
   * Submits the wizard's final configuration payload.
   *
   * @param {Object} payload - The `{rules: [...]}` configuration shape.
   * @returns {Promise<Object>} Resolves with the success response body.
   * @throws {SetupConfigureError} If the request fails, carrying the
   *   response status and parsed body.
   */
  async configure(payload) {
    const response = await fetch('/api/setup/configure', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    if (!response.ok) {
      const body = await response.json().catch(() => null);
      throw new SetupConfigureError(response.status, body);
    }
    return response.json();
  }
}

// Export class for testing or custom instances
export { SetupClient, SetupConfigureError };
