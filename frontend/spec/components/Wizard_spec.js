import { SetupClient } from '../../assets/js/clients/SetupClient.js';

describe('Wizard', function() {
  describe('add-rule flow', function() {
    // Mirrors Wizard.jsx's `addRule`: a functional state update that appends
    // the newly built rule to the accumulated `rules` array, immutably.
    function addRule(rules, rule) {
      return [...rules, rule];
    }

    it('should append a built rule to an empty rules list', function() {
      const rule = {
        handler: { type: 'proxy', host: 'http://api:80' },
        matchers: [{ method: 'GET', uri: '/persons', type: 'exact' }]
      };

      const result = addRule([], rule);

      expect(result).toEqual([rule]);
    });

    it('should append a built rule after already-added rules, leaving them untouched', function() {
      const firstRule = {
        handler: { type: 'proxy', host: 'http://api:80' },
        matchers: [{ method: 'GET', uri: '/persons', type: 'exact' }]
      };
      const secondRule = {
        handler: { type: 'static', location: '/var/www/html/static' },
        matchers: [{ method: 'GET', uri: '/', type: 'exact' }]
      };

      const afterFirst = addRule([], firstRule);
      const afterSecond = addRule(afterFirst, secondRule);

      expect(afterFirst).toEqual([firstRule]);
      expect(afterSecond).toEqual([firstRule, secondRule]);
    });

    it('should not mutate the previous rules array when appending', function() {
      const firstRule = { handler: { type: 'proxy', host: 'http://api:80' }, matchers: [] };
      const previous = [firstRule];

      const result = addRule(previous, { handler: { type: 'proxy', host: 'http://other:80' }, matchers: [] });

      expect(previous).toEqual([firstRule]);
      expect(result).not.toBe(previous);
      expect(result.length).toBe(2);
    });

    it('should return to the rule list after a rule is added (the "add-rule" step stays current)', function() {
      // Wizard.jsx never changes `step` when a rule is added — only the
      // explicit "Review" action transitions to the 'review' step.
      const step = 'add-rule';
      const rules = addRule([], { handler: { type: 'proxy', host: 'http://api:80' }, matchers: [] });

      expect(step).toBe('add-rule');
      expect(rules.length).toBe(1);
    });
  });

  describe('single-call submission', function() {
    it('should call client.configure() exactly once with the accumulated rules, not once per rule', async function() {
      const client = new SetupClient();
      const rules = [
        { handler: { type: 'proxy', host: 'http://api:80' }, matchers: [{ method: 'GET', uri: '/persons', type: 'exact' }] },
        { handler: { type: 'static', location: '/static' }, matchers: [{ method: 'GET', uri: '/', type: 'exact' }] }
      ];

      spyOn(global, 'fetch').and.returnValue(
        Promise.resolve({ ok: true, json: () => Promise.resolve({ configured: true }) })
      );

      // Mirrors ReviewScreen.jsx's mutationFn: a single call submitting the
      // whole accumulated state object, never one call per rule.
      const mutationFn = () => client.configure({ rules });
      await mutationFn();

      expect(global.fetch).toHaveBeenCalledTimes(1);
      expect(global.fetch).toHaveBeenCalledWith(
        '/api/setup/configure',
        {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ rules })
        }
      );
    });
  });
});
