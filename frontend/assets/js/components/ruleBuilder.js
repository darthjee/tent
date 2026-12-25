/**
 * Pure helpers backing `RuleForm`: translate the wizard's flat form state
 * into the `configuration.json` rule shape (`{"handler": ..., "matchers":
 * [...], "middlewares": [...]}`), without any React or DOM dependency so
 * they can be unit tested directly.
 *
 * Only the built-in middleware types named in the issue are exposed: each is
 * written with its `class`, and arbitrary custom classes are never built here.
 */

/**
 * Matcher types that share the generic `{method, uri, type}` shape (see
 * `Tent\Matchers\RequestMatcher::build`). `regex` is intentionally excluded:
 * it takes a `pattern` instead of `uri`, breaking that generic shape.
 */
const MATCHER_TYPES = ['exact', 'begins_with', 'ends_with'];

/**
 * PHP namespace of the built-in middlewares, as expected by the backend in a
 * middleware's `class` attribute.
 */
const MIDDLEWARE_NAMESPACE = 'Tent\\Middlewares\\';

/**
 * Field definitions for each built-in middleware type, used both to render
 * the middleware's small form and to build its configuration object.
 *
 * `kind` drives both the input rendered and how the raw string value is
 * converted: `text` (string as-is), `number` (parsed integer), `list`
 * (comma-separated strings), `map` (comma-separated `key:value` pairs) or
 * `select` (one of `options`).
 */
const MIDDLEWARE_FIELDS = {
  FileCacheMiddleware: [
    { name: 'location', label: 'Cache location', kind: 'text', required: true },
  ],
  CacheStalenessMiddleware: [
    { name: 'location', label: 'Cache location', kind: 'text', required: true },
    { name: 'host', label: 'Upstream host', kind: 'text', required: true },
    { name: 'maxAgeSeconds', label: 'Max age (seconds)', kind: 'number', required: true },
  ],
  CacheCleanupMiddleware: [
    { name: 'location', label: 'Cache location', kind: 'text', required: true },
    { name: 'clear', label: 'Clear targets (comma-separated)', kind: 'list', required: false },
  ],
  SetHeadersMiddleware: [
    { name: 'headers', label: 'Headers (name:value, comma-separated)', kind: 'map', required: true },
  ],
  RenameHeaderMiddleware: [
    { name: 'from', label: 'From header', kind: 'text', required: true },
    { name: 'to', label: 'To header', kind: 'text', required: true },
  ],
  SetPathMiddleware: [
    { name: 'path', label: 'Path', kind: 'text', required: true },
  ],
  FilterQueryParamsMiddleware: [
    { name: 'params', label: 'Params (comma-separated)', kind: 'list', required: false },
    { name: 'mode', label: 'Mode', kind: 'select', options: ['allow', 'deny'], required: true },
  ],
  RedirectMiddleware: [
    { name: 'pattern', label: 'Pattern (regex)', kind: 'text', required: true },
    { name: 'replacement', label: 'Replacement', kind: 'text', required: true },
  ],
};

const MIDDLEWARE_TYPES = Object.keys(MIDDLEWARE_FIELDS);

/**
 * Splits a comma-separated string into a trimmed, non-empty list.
 *
 * @param {string} raw - The raw comma-separated input.
 * @returns {string[]} The parsed list, empty when `raw` is blank.
 */
function parseList(raw) {
  return (raw || '')
    .split(',')
    .map((entry) => entry.trim())
    .filter((entry) => entry !== '');
}

/**
 * Parses a comma-separated list of `key:value` pairs into a plain object.
 *
 * @param {string} raw - The raw `key:value, key:value` input.
 * @returns {Object<string, string>} The parsed map, empty when `raw` is blank.
 */
function parseMap(raw) {
  const map = {};
  parseList(raw).forEach((pair) => {
    const [key, ...rest] = pair.split(':');
    if (key && key.trim() !== '') {
      map[key.trim()] = rest.join(':').trim();
    }
  });
  return map;
}

/**
 * Returns the raw value a field effectively holds: an unset `select` field
 * holds its first option, which is the one shown as selected.
 *
 * @param {Object} field - A field definition from `MIDDLEWARE_FIELDS`.
 * @param {string} raw   - The raw value entered for this field.
 * @returns {string} The effective raw value.
 */
function effectiveRawValue(field, raw) {
  return field.kind === 'select' ? raw || field.options[0] : raw;
}

/**
 * Converts one middleware field's raw string value per its `kind`.
 *
 * @param {Object} field - A field definition from `MIDDLEWARE_FIELDS`.
 * @param {string} raw   - The raw value entered for this field.
 * @returns {*} The converted value.
 */
function convertFieldValue(field, raw) {
  switch (field.kind) {
    case 'number':
      return Number(raw);
    case 'list':
      return parseList(raw);
    case 'map':
      return parseMap(raw);
    default:
      return raw;
  }
}

/**
 * Converts a middleware field's already-built value back into the raw
 * string the form input should display (the inverse of `convertFieldValue`),
 * used when loading an already-added rule back into the form for editing.
 *
 * @param {Object} field - A field definition from `MIDDLEWARE_FIELDS`.
 * @param {*}      value - The built value (string, number, array or object).
 * @returns {string} The raw form value.
 */
function fieldValueToRaw(field, value) {
  if (value === undefined || value === null) {
    return '';
  }

  if (field.kind === 'list') {
    return Array.isArray(value) ? value.join(', ') : String(value);
  }

  if (field.kind === 'map') {
    return Object.entries(value)
      .map(([key, entryValue]) => `${key}:${entryValue}`)
      .join(', ');
  }

  return String(value);
}

/**
 * Returns the short name of a built middleware, stripping the built-in
 * namespace from its `class`. Any other class is returned unchanged.
 *
 * @param {Object} middleware - A built middleware configuration (includes `class`).
 * @returns {string} The short name, e.g. `SetPathMiddleware`.
 */
function middlewareShortName(middleware) {
  const className = middleware.class || '';

  return className.startsWith(MIDDLEWARE_NAMESPACE)
    ? className.slice(MIDDLEWARE_NAMESPACE.length)
    : className;
}

/**
 * Converts a built middleware configuration object back into the
 * `{type, values}` shape the form uses, for editing an already-added rule.
 *
 * @param {Object} middleware - A built middleware configuration (includes `class`).
 * @returns {{type: string, values: Object<string,string>}}
 */
function middlewareToFormValues(middleware) {
  const type = middlewareShortName(middleware);
  const fields = MIDDLEWARE_FIELDS[type] || [];
  const values = {};
  fields.forEach((field) => {
    values[field.name] = fieldValueToRaw(field, middleware[field.name]);
  });
  return { type, values };
}

/**
 * Tells whether an already-built middleware field value is missing/malformed
 * for its `kind`, used by the review screen's analysis pass.
 *
 * @param {Object} field - A field definition from `MIDDLEWARE_FIELDS`.
 * @param {*}      value - The built value to check.
 * @returns {boolean} True when the value does not satisfy its field kind.
 */
function isFieldMissing(field, value) {
  switch (field.kind) {
    case 'number':
      return typeof value !== 'number' || Number.isNaN(value);
    case 'list':
      return !Array.isArray(value) || value.length === 0;
    case 'map':
      return typeof value !== 'object' || value === null || Object.keys(value).length === 0;
    default:
      return typeof value !== 'string' || value.trim() === '';
  }
}

/**
 * Tells whether a raw value is blank, or converts into an empty list or map.
 *
 * @param {Object} field - A field definition from `MIDDLEWARE_FIELDS`.
 * @param {string} raw   - The raw value entered for this field.
 * @returns {boolean} True when nothing was effectively entered.
 */
function isRawValueEmpty(field, raw) {
  if (!raw || raw.trim() === '') {
    return true;
  }

  if (field.kind === 'list') {
    return parseList(raw).length === 0;
  }

  return field.kind === 'map' && Object.keys(parseMap(raw)).length === 0;
}

/**
 * Validates one middleware field's raw string value. The raw string is
 * checked, not the converted value, since `Number('')` is `0`.
 *
 * @param {Object} field - A field definition from `MIDDLEWARE_FIELDS`.
 * @param {string} raw   - The raw value entered for this field.
 * @returns {string|null} The error message, or null when the value is valid.
 */
function fieldError(field, raw) {
  if (field.kind === 'select') {
    return field.options.includes(effectiveRawValue(field, raw))
      ? null
      : `${field.label} must be one of: ${field.options.join(', ')}.`;
  }

  if (isRawValueEmpty(field, raw)) {
    return field.required ? `${field.label} is required.` : null;
  }

  return field.kind === 'number' && !/^\d+$/.test(raw.trim())
    ? `${field.label} must be a non-negative integer.`
    : null;
}

/**
 * Validates the raw form values of one middleware.
 *
 * @param {string}                type   - One of `MIDDLEWARE_TYPES`.
 * @param {Object<string,string>} values - Raw string values keyed by field name.
 * @returns {Object<string,string>} Error messages keyed by field name, empty when valid.
 */
function middlewareErrors(type, values) {
  const errors = {};
  (MIDDLEWARE_FIELDS[type] || []).forEach((field) => {
    const error = fieldError(field, values[field.name]);
    if (error) {
      errors[field.name] = error;
    }
  });
  return errors;
}

/**
 * Builds a handler object from the wizard's handler type and value.
 *
 * @param {'proxy'|'static'} type  - The selected handler type.
 * @param {string}           value - The `host` (proxy) or `location` (static).
 * @returns {Object} `{type: 'proxy', host}` or `{type: 'static', location}`.
 */
function buildHandler(type, value) {
  return type === 'static' ? { type, location: value } : { type, host: value };
}

/**
 * Builds a matcher object from its form values.
 *
 * @param {{method: string, uri: string, type: string}} matcher - Raw matcher form values.
 * @returns {Object} The matcher configuration.
 */
function buildMatcher(matcher) {
  return { method: matcher.method, uri: matcher.uri, type: matcher.type };
}

/**
 * Tells whether a field should be left out of the built middleware: only
 * optional fields are omitted, when blank or converted into an empty list.
 *
 * @param {Object} field - A field definition from `MIDDLEWARE_FIELDS`.
 * @param {string} raw   - The raw value entered for this field.
 * @returns {boolean} True when the field must be omitted.
 */
function isBlankOptionalField(field, raw) {
  if (field.required) {
    return false;
  }

  if (!raw || raw.trim() === '') {
    return true;
  }

  return field.kind === 'list' && parseList(raw).length === 0;
}

/**
 * Builds a middleware configuration object from its type and raw field values.
 *
 * @param {string}               type   - One of `MIDDLEWARE_TYPES`.
 * @param {Object<string,string>} values - Raw string values keyed by field name.
 * @returns {Object} The middleware configuration, including its `class`.
 */
function buildMiddleware(type, values) {
  const fields = MIDDLEWARE_FIELDS[type] || [];
  const built = { class: `${MIDDLEWARE_NAMESPACE}${type}` };
  fields
    .filter((field) => !isBlankOptionalField(field, values[field.name]))
    .forEach((field) => {
      built[field.name] = convertFieldValue(field, effectiveRawValue(field, values[field.name]));
    });
  return built;
}

/**
 * Builds a full rule configuration object from the wizard's form state.
 *
 * @param {Object} params                   - The rule form state.
 * @param {'proxy'|'static'} params.handlerType  - The selected handler type.
 * @param {string}           params.handlerValue - The handler's `host`/`location`.
 * @param {Array}            params.matchers     - Raw matcher form values.
 * @param {Array}            params.middlewares  - `{type, values}` entries.
 * @returns {Object} `{handler, matchers, middlewares?}`.
 */
function buildRule({ handlerType, handlerValue, matchers, middlewares }) {
  const rule = {
    handler: buildHandler(handlerType, handlerValue),
    matchers: matchers.map(buildMatcher),
  };

  if (middlewares.length > 0) {
    rule.middlewares = middlewares.map((middleware) => buildMiddleware(middleware.type, middleware.values));
  }

  return rule;
}

export {
  MATCHER_TYPES,
  MIDDLEWARE_FIELDS,
  MIDDLEWARE_TYPES,
  parseList,
  parseMap,
  effectiveRawValue,
  convertFieldValue,
  fieldValueToRaw,
  middlewareShortName,
  middlewareToFormValues,
  isFieldMissing,
  middlewareErrors,
  buildHandler,
  buildMatcher,
  buildMiddleware,
  buildRule,
};
