import {
  MATCHER_TYPES,
  MIDDLEWARE_FIELDS,
  isFieldMissing,
  middlewareShortName,
} from '../components/ruleBuilder.js';

/**
 * Client-side structural analysis pass over the wizard's in-memory
 * `rules` array.
 *
 * This is a flagging tool only, never a fixer: it never mutates `rules`,
 * and it is scoped shallow and per-rule — each rule is checked in
 * isolation, with no cross-rule/matcher-ordering conflict detection
 * (explicitly out of scope, see the issue's "Client-side analysis pass"
 * section).
 */

/**
 * Checks a rule's handler for a missing required field.
 *
 * @param {Object} handler - The rule's handler configuration.
 * @returns {string[]} Warning messages, empty when the handler looks fine.
 */
function analyzeHandler(handler) {
  if (!handler) {
    return ['Rule is missing a handler.'];
  }

  if (handler.type === 'proxy' && (!handler.host || handler.host.trim() === '')) {
    return ['Proxy handler is missing a host.'];
  }

  if (handler.type === 'static' && (!handler.location || handler.location.trim() === '')) {
    return ['Static handler is missing a location.'];
  }

  return [];
}

/**
 * Checks a rule's matchers for missing fields or an unknown type.
 *
 * @param {Array} matchers - The rule's matcher configurations.
 * @returns {string[]} Warning messages, empty when every matcher looks fine.
 */
function analyzeMatchers(matchers) {
  if (!matchers || matchers.length === 0) {
    return ['Rule has no matchers.'];
  }

  const warnings = [];

  matchers.forEach((matcher, matcherIndex) => {
    if (!matcher.method || matcher.method.trim() === '') {
      warnings.push(`Matcher #${matcherIndex + 1} is missing a method.`);
    }
    if (!matcher.uri || matcher.uri.trim() === '') {
      warnings.push(`Matcher #${matcherIndex + 1} is missing a URI.`);
    }
    if (!MATCHER_TYPES.includes(matcher.type)) {
      warnings.push(`Matcher #${matcherIndex + 1} has an unknown match type "${matcher.type}".`);
    }
  });

  return warnings;
}

/**
 * Checks one middleware's required fields.
 *
 * @param {Object} middleware      - The middleware configuration (includes `class`).
 * @param {number} middlewareIndex - Position within the rule's middleware list.
 * @returns {string[]} Warning messages, empty when the middleware looks fine.
 */
function analyzeMiddleware(middleware, middlewareIndex) {
  const name = middlewareShortName(middleware);
  const fields = MIDDLEWARE_FIELDS[name];

  if (!fields) {
    return [`Middleware #${middlewareIndex + 1} has an unknown type "${name}".`];
  }

  return fields
    .filter((field) => field.required && isFieldMissing(field, middleware[field.name]))
    .map((field) => `${name} (middleware #${middlewareIndex + 1}) is missing "${field.label}".`);
}

/**
 * Checks a rule's middlewares.
 *
 * @param {Array} middlewares - The rule's middleware configurations.
 * @returns {string[]} Warning messages, empty when every middleware looks fine.
 */
function analyzeMiddlewares(middlewares) {
  return (middlewares || []).flatMap(analyzeMiddleware);
}

/**
 * Analyzes a single rule in isolation.
 *
 * @param {Object} rule - A built rule configuration.
 * @returns {string[]} Warning messages for this rule, empty when it looks fine.
 */
function analyzeRule(rule) {
  return [
    ...analyzeHandler(rule.handler),
    ...analyzeMatchers(rule.matchers),
    ...analyzeMiddlewares(rule.middlewares),
  ];
}

/**
 * Analyzes every rule, returning one entry per warning found.
 *
 * @param {Array} rules - The wizard's in-memory `rules` array.
 * @returns {{ruleIndex: number, message: string}[]} Warnings, empty when none are found.
 */
function analyzeRules(rules) {
  return rules.flatMap((rule, ruleIndex) => (
    analyzeRule(rule).map((message) => ({ ruleIndex, message }))
  ));
}

export { analyzeRules, analyzeRule, analyzeHandler, analyzeMatchers, analyzeMiddlewares };
