import { readFileSync } from 'node:fs';
import {
  MIDDLEWARE_FIELDS,
  MIDDLEWARE_TYPES,
  buildMiddleware,
  buildRule,
  middlewareErrors,
  middlewareShortName,
  middlewareToFormValues,
} from '../../assets/js/components/ruleBuilder.js';

const fixture = JSON.parse(
  readFileSync(new URL('../fixtures/wizard_rules.json', import.meta.url), 'utf8')
);

const FORM_INPUTS = [
  ['file-cache', 'FileCacheMiddleware', { location: './cache' }],
  ['cache-staleness', 'CacheStalenessMiddleware', { location: './cache', host: 'http://api:80', maxAgeSeconds: '60' }],
  ['cache-cleanup', 'CacheCleanupMiddleware', { location: './cache', clear: '' }],
  ['set-headers', 'SetHeadersMiddleware', { headers: 'Host:backend.local' }],
  ['rename-header', 'RenameHeaderMiddleware', { from: 'Host', to: 'X-Forwarded-Host' }],
  ['set-path', 'SetPathMiddleware', { path: '/index.html' }],
  ['filter-query', 'FilterQueryParamsMiddleware', { params: 'page, limit', mode: 'allow' }],
  ['redirect', 'RedirectMiddleware', { pattern: '#^/old/(.*)$#', replacement: '/new/$1' }]
];

describe('ruleBuilder', function() {
  describe('buildRule', function() {
    it('should build the rules of the shared fixture', function() {
      const rules = FORM_INPUTS.map(([uri, type, values]) => buildRule({
        handlerType: 'proxy',
        handlerValue: 'http://api:80',
        matchers: [{ method: 'GET', uri: `/${uri}`, type: 'exact' }],
        middlewares: [{ type, values }]
      }));

      expect({ rules }).toEqual(fixture);
    });

    it('should have a fixture covering every middleware type', function() {
      const names = fixture.rules.flatMap((rule) => rule.middlewares.map(middlewareShortName));

      expect(names).toEqual(MIDDLEWARE_TYPES);
    });
  });

  describe('buildMiddleware', function() {
    ['', '   ', ', ,', undefined].forEach((raw) => {
      it(`should omit an optional list given as ${JSON.stringify(raw)}`, function() {
        const middleware = buildMiddleware('CacheCleanupMiddleware', { location: './cache', clear: raw });

        expect(Object.keys(middleware)).toEqual(['class', 'location']);
      });
    });

    it('should keep a filled optional list', function() {
      const middleware = buildMiddleware('CacheCleanupMiddleware', { location: './cache', clear: 'a, b' });

      expect(middleware.clear).toEqual(['a', 'b']);
    });

    it('should keep a blank required field', function() {
      const middleware = buildMiddleware('SetPathMiddleware', { path: '' });

      expect(middleware.path).toEqual('');
    });
  });

  describe('buildMiddleware with a select field', function() {
    ['', undefined].forEach((raw) => {
      it(`should use the first option for ${JSON.stringify(raw)}`, function() {
        const middleware = buildMiddleware('FilterQueryParamsMiddleware', { mode: raw });

        expect(middleware.mode).toEqual('allow');
      });
    });

    it('should keep an existing value on edit', function() {
      const built = buildMiddleware('FilterQueryParamsMiddleware', { mode: 'deny' });
      const { type, values } = middlewareToFormValues(built);

      expect(buildMiddleware(type, values).mode).toEqual('deny');
    });
  });

  describe('middlewareErrors', function() {
    FORM_INPUTS.forEach(([, type, values]) => {
      it(`should accept a filled ${type}`, function() {
        expect(middlewareErrors(type, values)).toEqual({});
      });
    });

    MIDDLEWARE_TYPES.forEach((type) => {
      MIDDLEWARE_FIELDS[type]
        .filter((field) => field.required && field.kind !== 'select')
        .forEach((field) => {
          it(`should require ${field.name} of ${type}`, function() {
            expect(middlewareErrors(type, { [field.name]: '  ' })[field.name]).toBeDefined();
          });
        });
    });

    it('should reject a required map converting into an empty map', function() {
      expect(middlewareErrors('SetHeadersMiddleware', { headers: ' , :x' }).headers).toBeDefined();
    });

    ['', '-1', '1.5', 'abc', '1e3'].forEach((maxAgeSeconds) => {
      it(`should reject ${JSON.stringify(maxAgeSeconds)} as maxAgeSeconds`, function() {
        const errors = middlewareErrors('CacheStalenessMiddleware', { maxAgeSeconds });

        expect(errors.maxAgeSeconds).toBeDefined();
      });
    });

    ['0', '60'].forEach((maxAgeSeconds) => {
      it(`should accept ${maxAgeSeconds} as maxAgeSeconds`, function() {
        const errors = middlewareErrors('CacheStalenessMiddleware', { maxAgeSeconds });

        expect(errors.maxAgeSeconds).toBeUndefined();
      });
    });

    it('should accept blank optional fields and an unset select', function() {
      expect(middlewareErrors('FilterQueryParamsMiddleware', { params: '' })).toEqual({});
    });

    it('should reject a select value outside of the options', function() {
      expect(middlewareErrors('FilterQueryParamsMiddleware', { mode: 'other' }).mode).toBeDefined();
    });
  });

  describe('middlewareShortName', function() {
    it('should return a class outside the built-in namespace unchanged', function() {
      expect(middlewareShortName({ class: 'App\\CustomMiddleware' })).toEqual('App\\CustomMiddleware');
    });
  });

  describe('middlewareToFormValues', function() {
    fixture.rules.forEach(({ middlewares: [middleware] }) => {
      it(`should round-trip ${middleware.class}`, function() {
        const { type, values } = middlewareToFormValues(middleware);

        expect(buildMiddleware(type, values)).toEqual(middleware);
      });
    });
  });
});
