import { SetupClient } from '../../../assets/js/clients/SetupClient.js';

describe('SetupClient', function() {
  let client;

  beforeEach(function() {
    client = new SetupClient();
  });

  describe('status()', function() {
    it('should fetch setup status successfully', async function() {
      const mockStatus = { configured: false };

      spyOn(global, 'fetch').and.returnValue(
        Promise.resolve({
          ok: true,
          json: () => Promise.resolve(mockStatus)
        })
      );

      const result = await client.status();

      expect(global.fetch).toHaveBeenCalledWith('/api/setup/status');
      expect(result).toEqual(mockStatus);
    });

    it('should throw error when fetch fails', async function() {
      spyOn(global, 'fetch').and.returnValue(
        Promise.resolve({
          ok: false,
          status: 500
        })
      );

      try {
        await client.status();
        fail('Expected an error to be thrown');
      } catch (error) {
        expect(error.message).toBe('Failed to fetch setup status');
      }

      expect(global.fetch).toHaveBeenCalledWith('/api/setup/status');
    });

    it('should throw error when fetch rejects', async function() {
      const networkError = new Error('Network error');
      spyOn(global, 'fetch').and.returnValue(
        Promise.reject(networkError)
      );

      try {
        await client.status();
        fail('Expected an error to be thrown');
      } catch (error) {
        expect(error).toBe(networkError);
      }
    });
  });
});
