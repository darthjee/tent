# SetupClient

A fetch wrapper for the two setup endpoints, in the same style as `dev/frontend/assets/js/clients/PersonClient.js` (a plain ES class, one method per endpoint), with one difference: `PersonClient`'s methods throw a generic `Error` on any non-`ok` response, but the wizard needs to branch on the *specific* status code (`400`/`409`/`404`) of a failed `configure()` call — see [04](04-analysis-pass-and-edge-cases.md). So `configure()`'s failure path must preserve the status and parsed body.

Relies on: [frontend-design.md § Error handling for a lock race](../../../specs/first-run-configuration-flow-for-tent/frontend-design.md#error-handling-for-a-lock-race) and [backend-design.md § Atomic write and concurrency](../../../specs/first-run-configuration-flow-for-tent/backend-design.md#atomic-write-and-concurrency).

```js
class SetupConfigureError extends Error {
  constructor(status, body) {
    super(body?.error || 'Failed to submit configuration');
    this.status = status;
    this.body = body;
  }
}

class SetupClient {
  async status() {
    const response = await fetch('/api/setup/status');
    if (!response.ok) {
      throw new Error('Failed to fetch setup status');
    }
    return response.json();
  }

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

export { SetupClient, SetupConfigureError };
```

`status()` deliberately stays generic (any failure there is just "unreachable", per [frontend-design.md § When the wizard shows](../../../specs/first-run-configuration-flow-for-tent/frontend-design.md#when-the-wizard-shows) — no distinct handling per status code needed).

## Files to Change

- `frontend/assets/js/clients/SetupClient.js` (new)
