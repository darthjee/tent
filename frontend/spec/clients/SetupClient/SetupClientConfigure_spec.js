import { SetupClient, SetupConfigureError } from '../../../assets/js/clients/SetupClient.js';

describe('SetupClient', function() {
  let client;

  beforeEach(function() {
    client = new SetupClient();
  });

  describe('configure()', function() {
    const payload = { rules: [] };

    it('should submit the configuration successfully', async function() {
      const mockResponse = { ok: true };

      spyOn(global, 'fetch').and.returnValue(
        Promise.resolve({
          ok: true,
          json: () => Promise.resolve(mockResponse)
        })
      );

      const result = await client.configure(payload);

      expect(global.fetch).toHaveBeenCalledWith(
        '/api/setup/configure',
        {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload)
        }
      );
      expect(result).toEqual(mockResponse);
    });

    it('should throw a SetupConfigureError with status and body on 400 invalid_configuration', async function() {
      const mockBody = { error: 'invalid_configuration', details: 'rules must not be empty' };

      spyOn(global, 'fetch').and.returnValue(
        Promise.resolve({
          ok: false,
          status: 400,
          json: () => Promise.resolve(mockBody)
        })
      );

      try {
        await client.configure(payload);
        fail('Expected a SetupConfigureError to be thrown');
      } catch (error) {
        expect(error instanceof SetupConfigureError).toBe(true);
        expect(error.status).toBe(400);
        expect(error.body).toEqual(mockBody);
      }
    });

    it('should throw a SetupConfigureError with status and body on 409 already_configured', async function() {
      const mockBody = { error: 'already_configured' };

      spyOn(global, 'fetch').and.returnValue(
        Promise.resolve({
          ok: false,
          status: 409,
          json: () => Promise.resolve(mockBody)
        })
      );

      try {
        await client.configure(payload);
        fail('Expected a SetupConfigureError to be thrown');
      } catch (error) {
        expect(error instanceof SetupConfigureError).toBe(true);
        expect(error.status).toBe(409);
        expect(error.body).toEqual(mockBody);
      }
    });

    it('should throw a SetupConfigureError with status and null body on 404', async function() {
      spyOn(global, 'fetch').and.returnValue(
        Promise.resolve({
          ok: false,
          status: 404,
          json: () => Promise.reject(new Error('no body'))
        })
      );

      try {
        await client.configure(payload);
        fail('Expected a SetupConfigureError to be thrown');
      } catch (error) {
        expect(error instanceof SetupConfigureError).toBe(true);
        expect(error.status).toBe(404);
        expect(error.body).toBeNull();
      }
    });
  });
});
