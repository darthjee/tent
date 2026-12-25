import { resolveSetupView } from '../../assets/js/lib/setupStatusView.js';
import { SetupClient } from '../../assets/js/clients/SetupClient.js';

describe('App', function() {
  describe('GET /api/setup/status outcomes', function() {
    it('should resolve to "configured" (renders nothing) when configured is true', function() {
      const view = resolveSetupView({ isLoading: false, isError: false, data: { configured: true } });

      expect(view).toBe('configured');
    });

    it('should resolve to "wizard" (renders the wizard) when configured is false', function() {
      const view = resolveSetupView({ isLoading: false, isError: false, data: { configured: false } });

      expect(view).toBe('wizard');
    });

    it('should resolve to "error" (renders the inline "Unable to reach Tent" message) on a fetch failure', function() {
      const view = resolveSetupView({ isLoading: false, isError: true, data: undefined });

      expect(view).toBe('error');
    });

    it('should resolve to "loading" while the status query is in flight', function() {
      const view = resolveSetupView({ isLoading: true, isError: false, data: undefined });

      expect(view).toBe('loading');
    });
  });

  describe('status fetch wiring', function() {
    it('should request /api/setup/status exactly once, with no polling parameters of its own', async function() {
      spyOn(global, 'fetch').and.returnValue(
        Promise.resolve({ ok: true, json: () => Promise.resolve({ configured: false }) })
      );

      const client = new SetupClient();
      const result = await client.status();

      expect(global.fetch).toHaveBeenCalledTimes(1);
      expect(global.fetch).toHaveBeenCalledWith('/api/setup/status');
      expect(resolveSetupView({ isLoading: false, isError: false, data: result })).toBe('wizard');
    });
  });
});
