import { analyzeRules } from '../../assets/js/lib/analyzeRules.js';

describe('analyzeRules', function() {
  it('should return no warnings for a fully-valid rule set', function() {
    const rules = [
      {
        handler: { type: 'proxy', host: 'http://api:80' },
        matchers: [{ method: 'GET', uri: '/persons', type: 'exact' }],
        middlewares: [{ class: 'Tent\\Middlewares\\SetPathMiddleware', path: '/index.html' }]
      }
    ];

    expect(analyzeRules(rules)).toEqual([]);
  });

  it('should flag a proxy handler missing a host', function() {
    const rules = [
      {
        handler: { type: 'proxy', host: '' },
        matchers: [{ method: 'GET', uri: '/persons', type: 'exact' }]
      }
    ];

    const warnings = analyzeRules(rules);

    expect(warnings).toEqual([{ ruleIndex: 0, message: 'Proxy handler is missing a host.' }]);
  });

  it('should flag a static handler missing a location', function() {
    const rules = [
      {
        handler: { type: 'static', location: '' },
        matchers: [{ method: 'GET', uri: '/', type: 'exact' }]
      }
    ];

    const warnings = analyzeRules(rules);

    expect(warnings).toEqual([{ ruleIndex: 0, message: 'Static handler is missing a location.' }]);
  });

  it('should flag a rule with no matchers', function() {
    const rules = [
      {
        handler: { type: 'proxy', host: 'http://api:80' },
        matchers: []
      }
    ];

    const warnings = analyzeRules(rules);

    expect(warnings).toEqual([{ ruleIndex: 0, message: 'Rule has no matchers.' }]);
  });

  it('should flag a matcher missing a method', function() {
    const rules = [
      {
        handler: { type: 'proxy', host: 'http://api:80' },
        matchers: [{ method: '', uri: '/persons', type: 'exact' }]
      }
    ];

    const warnings = analyzeRules(rules);

    expect(warnings).toEqual([{ ruleIndex: 0, message: 'Matcher #1 is missing a method.' }]);
  });

  it('should flag a matcher missing a URI', function() {
    const rules = [
      {
        handler: { type: 'proxy', host: 'http://api:80' },
        matchers: [{ method: 'GET', uri: '', type: 'exact' }]
      }
    ];

    const warnings = analyzeRules(rules);

    expect(warnings).toEqual([{ ruleIndex: 0, message: 'Matcher #1 is missing a URI.' }]);
  });

  it('should flag a matcher with an unknown match type', function() {
    const rules = [
      {
        handler: { type: 'proxy', host: 'http://api:80' },
        matchers: [{ method: 'GET', uri: '/persons', type: 'regex' }]
      }
    ];

    const warnings = analyzeRules(rules);

    expect(warnings).toEqual([
      { ruleIndex: 0, message: 'Matcher #1 has an unknown match type "regex".' }
    ]);
  });

  it('should flag a middleware missing a required field', function() {
    const rules = [
      {
        handler: { type: 'proxy', host: 'http://api:80' },
        matchers: [{ method: 'GET', uri: '/persons', type: 'exact' }],
        middlewares: [{ class: 'Tent\\Middlewares\\RenameHeaderMiddleware', from: 'Host', to: '' }]
      }
    ];

    const warnings = analyzeRules(rules);

    expect(warnings).toEqual([
      { ruleIndex: 0, message: 'RenameHeaderMiddleware (middleware #1) is missing "To header".' }
    ]);
  });

  it('should flag a middleware with an unknown type', function() {
    const rules = [
      {
        handler: { type: 'proxy', host: 'http://api:80' },
        matchers: [{ method: 'GET', uri: '/persons', type: 'exact' }],
        middlewares: [{ class: 'Tent\\Middlewares\\CustomMiddleware' }]
      }
    ];

    const warnings = analyzeRules(rules);

    expect(warnings).toEqual([
      { ruleIndex: 0, message: 'Middleware #1 has an unknown type "CustomMiddleware".' }
    ]);
  });

  it('should report an unknown class outside the built-in namespace in full', function() {
    const rules = [
      {
        handler: { type: 'proxy', host: 'http://api:80' },
        matchers: [{ method: 'GET', uri: '/persons', type: 'exact' }],
        middlewares: [{ class: 'App\\CustomMiddleware' }]
      }
    ];

    const warnings = analyzeRules(rules);

    expect(warnings).toEqual([
      { ruleIndex: 0, message: 'Middleware #1 has an unknown type "App\\CustomMiddleware".' }
    ]);
  });

  it('should not mutate the input rules array', function() {
    const rules = [
      {
        handler: { type: 'proxy', host: '' },
        matchers: []
      }
    ];
    const snapshot = JSON.parse(JSON.stringify(rules));

    analyzeRules(rules);

    expect(rules).toEqual(snapshot);
  });
});
