import { useState } from 'react';
import {
  MATCHER_TYPES,
  MIDDLEWARE_FIELDS,
  MIDDLEWARE_TYPES,
  buildRule,
  effectiveRawValue,
  middlewareErrors,
  middlewareToFormValues,
} from './ruleBuilder';

const EMPTY_MATCHER = { method: 'GET', uri: '', type: 'exact' };
const EMPTY_MIDDLEWARE = { type: MIDDLEWARE_TYPES[0], values: {} };

/**
 * Summarizes an already-added rule for the rule list.
 *
 * @param {Object} rule - A built rule configuration.
 * @returns {string} A short, human-readable description.
 */
function describeRule(rule) {
  const handlerSummary = rule.handler.type === 'static'
    ? `static → ${rule.handler.location}`
    : `proxy → ${rule.handler.host}`;
  const matcherSummary = rule.matchers.map((matcher) => `${matcher.method} ${matcher.uri} (${matcher.type})`).join(', ');
  return `${handlerSummary} | ${matcherSummary}`;
}

/**
 * Loads an already-added rule back into the flat form state used while editing it.
 *
 * @param {Object} rule - A built rule configuration.
 * @returns {Object} The equivalent form state.
 */
function ruleToFormState(rule) {
  return {
    handlerType: rule.handler.type,
    handlerValue: rule.handler.type === 'static' ? rule.handler.location : rule.handler.host,
    matchers: rule.matchers.map((matcher) => ({ ...matcher })),
    middlewares: (rule.middlewares || []).map(middlewareToFormValues),
  };
}

/**
 * The "Add rule" step: builds one rule at a time (handler, matchers,
 * middlewares) and appends it to `rules`. Already-added rules can be
 * edited or removed from the list below the form.
 */
export default function RuleForm({ rules, onAddRule, onUpdateRule, onRemoveRule, onReview }) {
  const [handlerType, setHandlerType] = useState('proxy');
  const [handlerValue, setHandlerValue] = useState('');
  const [matchers, setMatchers] = useState([{ ...EMPTY_MATCHER }]);
  const [middlewares, setMiddlewares] = useState([]);
  const [editingIndex, setEditingIndex] = useState(null);

  const resetForm = () => {
    setHandlerType('proxy');
    setHandlerValue('');
    setMatchers([{ ...EMPTY_MATCHER }]);
    setMiddlewares([]);
    setEditingIndex(null);
  };

  const startEdit = (index) => {
    const formState = ruleToFormState(rules[index]);
    setHandlerType(formState.handlerType);
    setHandlerValue(formState.handlerValue);
    setMatchers(formState.matchers);
    setMiddlewares(formState.middlewares);
    setEditingIndex(index);
  };

  const updateMatcher = (index, field, value) => {
    setMatchers((previous) => previous.map((matcher, i) => (
      i === index ? { ...matcher, [field]: value } : matcher
    )));
  };

  const updateMiddlewareField = (index, fieldName, value) => {
    setMiddlewares((previous) => previous.map((middleware, i) => (
      i === index ? { ...middleware, values: { ...middleware.values, [fieldName]: value } } : middleware
    )));
  };

  const updateMiddlewareType = (index, type) => {
    setMiddlewares((previous) => previous.map((middleware, i) => (
      i === index ? { type, values: {} } : middleware
    )));
  };

  const canSubmit = handlerValue.trim() !== ''
    && matchers.length > 0
    && matchers.every((matcher) => matcher.method.trim() !== '' && matcher.uri.trim() !== '')
    && middlewares.every(({ type, values }) => Object.keys(middlewareErrors(type, values)).length === 0);

  const handleSubmit = (event) => {
    event.preventDefault();
    if (!canSubmit) {
      return;
    }

    const rule = buildRule({ handlerType, handlerValue, matchers, middlewares });

    if (editingIndex === null) {
      onAddRule(rule);
    } else {
      onUpdateRule(editingIndex, rule);
    }

    resetForm();
  };

  return (
    <div className="container mt-4">
      <h2>Add rule</h2>

      <RuleList rules={rules} onEdit={startEdit} onRemove={onRemoveRule} />

      <form onSubmit={handleSubmit}>
        <HandlerFields
          handlerType={handlerType}
          handlerValue={handlerValue}
          onHandlerTypeChange={setHandlerType}
          onHandlerValueChange={setHandlerValue}
        />

        <MatcherFields
          matchers={matchers}
          onAdd={() => setMatchers((previous) => [...previous, { ...EMPTY_MATCHER }])}
          onChange={updateMatcher}
          onRemove={(index) => setMatchers((previous) => previous.filter((_, i) => i !== index))}
        />

        <MiddlewareFields
          middlewares={middlewares}
          onAdd={() => setMiddlewares((previous) => [...previous, { ...EMPTY_MIDDLEWARE }])}
          onTypeChange={updateMiddlewareType}
          onFieldChange={updateMiddlewareField}
          onRemove={(index) => setMiddlewares((previous) => previous.filter((_, i) => i !== index))}
        />

        <div className="d-flex gap-2 mt-3">
          <button type="submit" className="btn btn-primary" disabled={!canSubmit}>
            {editingIndex === null ? 'Add rule' : 'Save rule'}
          </button>
          {editingIndex !== null && (
            <button type="button" className="btn btn-secondary" onClick={resetForm}>
              Cancel edit
            </button>
          )}
          <button type="button" className="btn btn-outline-primary ms-auto" onClick={onReview}>
            Review
          </button>
        </div>
      </form>
    </div>
  );
}

function RuleList({ rules, onEdit, onRemove }) {
  if (rules.length === 0) {
    return <p className="text-muted">No rules added yet.</p>;
  }

  return (
    <ul className="list-group mb-3">
      {rules.map((rule, index) => (
        <li key={index} className="list-group-item d-flex justify-content-between align-items-center">
          <span>{describeRule(rule)}</span>
          <span>
            <button type="button" className="btn btn-sm btn-link" onClick={() => onEdit(index)}>
              Edit
            </button>
            <button type="button" className="btn btn-sm btn-link text-danger" onClick={() => onRemove(index)}>
              Remove
            </button>
          </span>
        </li>
      ))}
    </ul>
  );
}

function HandlerFields({ handlerType, handlerValue, onHandlerTypeChange, onHandlerValueChange }) {
  return (
    <div className="mb-3">
      <label className="form-label">Handler</label>
      <select
        className="form-select mb-2"
        value={handlerType}
        onChange={(event) => onHandlerTypeChange(event.target.value)}
      >
        <option value="proxy">proxy</option>
        <option value="static">static</option>
      </select>
      <input
        type="text"
        className="form-control"
        placeholder={handlerType === 'static' ? 'Location' : 'Host'}
        value={handlerValue}
        onChange={(event) => onHandlerValueChange(event.target.value)}
      />
    </div>
  );
}

function MatcherFields({ matchers, onAdd, onChange, onRemove }) {
  return (
    <div className="mb-3">
      <label className="form-label">Matchers</label>
      {matchers.map((matcher, index) => (
        <div key={index} className="d-flex gap-2 mb-2">
          <input
            type="text"
            className="form-control"
            placeholder="Method"
            value={matcher.method}
            onChange={(event) => onChange(index, 'method', event.target.value)}
          />
          <input
            type="text"
            className="form-control"
            placeholder="URI"
            value={matcher.uri}
            onChange={(event) => onChange(index, 'uri', event.target.value)}
          />
          <select
            className="form-select"
            value={matcher.type}
            onChange={(event) => onChange(index, 'type', event.target.value)}
          >
            {MATCHER_TYPES.map((type) => <option key={type} value={type}>{type}</option>)}
          </select>
          <button type="button" className="btn btn-outline-danger" onClick={() => onRemove(index)}>
            &times;
          </button>
        </div>
      ))}
      <button type="button" className="btn btn-sm btn-outline-secondary" onClick={onAdd}>
        Add matcher
      </button>
    </div>
  );
}

function MiddlewareFields({ middlewares, onAdd, onTypeChange, onFieldChange, onRemove }) {
  return (
    <div className="mb-3">
      <label className="form-label">Middlewares (optional)</label>
      {middlewares.map((middleware, index) => (
        <div key={index} className="border rounded p-2 mb-2">
          <div className="d-flex gap-2 mb-2">
            <select
              className="form-select"
              value={middleware.type}
              onChange={(event) => onTypeChange(index, event.target.value)}
            >
              {MIDDLEWARE_TYPES.map((type) => <option key={type} value={type}>{type}</option>)}
            </select>
            <button type="button" className="btn btn-outline-danger" onClick={() => onRemove(index)}>
              &times;
            </button>
          </div>
          <MiddlewareInputs
            middleware={middleware}
            onFieldChange={(fieldName, value) => onFieldChange(index, fieldName, value)}
          />
        </div>
      ))}
      <button type="button" className="btn btn-sm btn-outline-secondary" onClick={onAdd}>
        Add middleware
      </button>
    </div>
  );
}

function MiddlewareInputs({ middleware, onFieldChange }) {
  const errors = middlewareErrors(middleware.type, middleware.values);

  return (MIDDLEWARE_FIELDS[middleware.type] || []).map((field) => (
    <MiddlewareInput
      key={field.name}
      field={field}
      value={middleware.values[field.name]}
      error={errors[field.name]}
      onChange={(value) => onFieldChange(field.name, value)}
    />
  ));
}

function MiddlewareInput({ field, value, error, onChange }) {
  const invalidClass = error ? ' is-invalid' : '';

  return (
    <div className="mb-2">
      {field.kind === 'select' ? (
        <select
          className={`form-select${invalidClass}`}
          aria-label={field.label}
          value={effectiveRawValue(field, value)}
          onChange={(event) => onChange(event.target.value)}
        >
          {field.options.map((option) => <option key={option} value={option}>{option}</option>)}
        </select>
      ) : (
        <input
          type="text"
          className={`form-control${invalidClass}`}
          placeholder={field.label}
          value={value || ''}
          onChange={(event) => onChange(event.target.value)}
        />
      )}
      {error && <div className="invalid-feedback">{error}</div>}
    </div>
  );
}
