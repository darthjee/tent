import {
  isAlreadyConfiguredError,
  groupWarningsByRule,
  resolveInvalidConfigurationError,
  resolveErrorDetails,
  isSubmitDisabled,
} from '../../assets/js/lib/reviewScreenHelpers.js';
import { SetupConfigureError } from '../../assets/js/clients/SetupClient.js';

describe('ReviewScreen', function() {
  describe('zero-rules guard', function() {
    it('should disable submit when there are no rules', function() {
      const mutation = { isPending: false, isSuccess: false };

      expect(isSubmitDisabled([], mutation)).toBe(true);
    });

    it('should enable submit when there is at least one rule and the mutation is idle', function() {
      const mutation = { isPending: false, isSuccess: false };
      const rules = [{ handler: { type: 'proxy', host: 'http://api:80' }, matchers: [] }];

      expect(isSubmitDisabled(rules, mutation)).toBe(false);
    });

    it('should disable submit while the mutation is pending, even with rules present', function() {
      const mutation = { isPending: true, isSuccess: false };
      const rules = [{ handler: { type: 'proxy', host: 'http://api:80' }, matchers: [] }];

      expect(isSubmitDisabled(rules, mutation)).toBe(true);
    });
  });

  describe('400/409/404 branches', function() {
    it('should treat 409 already_configured as an already-configured error', function() {
      const error = new SetupConfigureError(409, { error: 'already_configured' });

      expect(isAlreadyConfiguredError(error)).toBe(true);
    });

    it('should treat 404 as an already-configured error', function() {
      const error = new SetupConfigureError(404, null);

      expect(isAlreadyConfiguredError(error)).toBe(true);
    });

    it('should not treat 400 invalid_configuration as an already-configured error', function() {
      const error = new SetupConfigureError(400, { error: 'invalid_configuration' });

      expect(isAlreadyConfiguredError(error)).toBe(false);
    });

    it('should resolve the inline message for a 400 invalid_configuration failure', function() {
      const error = new SetupConfigureError(400, { error: 'invalid_configuration' });
      const mutation = { isError: true, error };

      expect(resolveInvalidConfigurationError(mutation)).toBe('invalid_configuration');
    });

    it('should resolve no inline message for a 409/404 failure (the terminal screen is shown instead)', function() {
      const error = new SetupConfigureError(409, { error: 'already_configured' });
      const mutation = { isError: true, error };

      expect(resolveInvalidConfigurationError(mutation)).toBeNull();
    });

    it('should resolve no inline message when the mutation has not failed', function() {
      const mutation = { isError: false, error: null };

      expect(resolveInvalidConfigurationError(mutation)).toBeNull();
    });

    it('should preserve rules state on a 400 failure (the rules array is never touched)', function() {
      const rules = [{ handler: { type: 'proxy', host: 'http://api:80' }, matchers: [] }];
      const snapshot = JSON.parse(JSON.stringify(rules));
      const error = new SetupConfigureError(400, { error: 'invalid_configuration' });

      resolveInvalidConfigurationError({ isError: true, error });

      expect(rules).toEqual(snapshot);
    });
  });

  describe('server error details', function() {
    const failure = (body) => ({ isError: true, error: new SetupConfigureError(400, body) });

    it('should list each failing rule with a one-based number', function() {
      const mutation = failure({
        error: 'invalid_configuration',
        details: [
          { rule: 0, message: "Invalid redirect pattern '/old'." },
          { rule: 2, message: 'rule could not be built' },
        ],
      });

      expect(resolveErrorDetails(mutation)).toEqual([
        "Rule #1: Invalid redirect pattern '/old'.",
        'Rule #3: rule could not be built',
      ]);
    });

    it('should return no lines without details, keeping the error text', function() {
      const mutation = failure({ error: 'invalid_configuration' });

      expect(resolveErrorDetails(mutation)).toEqual([]);
      expect(resolveInvalidConfigurationError(mutation)).toBe('invalid_configuration');
    });

    it('should return no lines when the response has no body', function() {
      expect(resolveErrorDetails(failure(null))).toEqual([]);
    });

    it('should return no lines when the mutation has not failed', function() {
      expect(resolveErrorDetails({ isError: false, error: null })).toEqual([]);
    });
  });

  describe('analysis-pass warnings', function() {
    it('should group warnings by rule index without blocking submission', function() {
      const warnings = [
        { ruleIndex: 0, message: 'Proxy handler is missing a host.' },
        { ruleIndex: 0, message: 'Rule has no matchers.' },
        { ruleIndex: 1, message: 'Matcher #1 is missing a method.' },
      ];

      const grouped = groupWarningsByRule(warnings);

      expect(grouped).toEqual({
        0: ['Proxy handler is missing a host.', 'Rule has no matchers.'],
        1: ['Matcher #1 is missing a method.'],
      });

      // Warnings are advisory only: the zero-rules guard is the only thing
      // that disables submit.
      const mutation = { isPending: false, isSuccess: false };
      const rules = [
        { handler: { type: 'proxy', host: '' }, matchers: [] },
        { handler: { type: 'proxy', host: 'http://api:80' }, matchers: [{ method: '', uri: '/x', type: 'exact' }] },
      ];

      expect(isSubmitDisabled(rules, mutation)).toBe(false);
    });

    it('should return no groups when there are no warnings', function() {
      expect(groupWarningsByRule([])).toEqual({});
    });
  });
});
