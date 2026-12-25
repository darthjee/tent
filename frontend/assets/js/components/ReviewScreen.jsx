import { useMutation } from '@tanstack/react-query';
import { SetupClient, SetupConfigureError } from '../clients/SetupClient';
import { analyzeRules } from '../lib/analyzeRules';

const client = new SetupClient();

/**
 * Tells whether a configure failure means another request won the setup
 * lock race: both a `409` (truly concurrent) and a `404` (the winner
 * already deregistered the setup routes) mean the same thing to the
 * operator, and both lead to the terminal "already configured" screen.
 *
 * @param {Error} error - The error thrown by `SetupClient#configure`.
 * @returns {boolean}
 */
function isAlreadyConfiguredError(error) {
  return error instanceof SetupConfigureError && (error.status === 409 || error.status === 404);
}

/**
 * Groups the analysis pass's warnings by the rule they apply to.
 *
 * @param {{ruleIndex: number, message: string}[]} warnings - The analysis pass's output.
 * @returns {Object<number, string[]>} Messages keyed by `ruleIndex`.
 */
function groupWarningsByRule(warnings) {
  const grouped = {};
  warnings.forEach(({ ruleIndex, message }) => {
    grouped[ruleIndex] = grouped[ruleIndex] || [];
    grouped[ruleIndex].push(message);
  });
  return grouped;
}

/**
 * Resolves the inline error message for a non-"already configured" failure
 * (e.g. a `400 invalid_configuration` response), or `null` when there is
 * none to show.
 *
 * @param {ReturnType<typeof useMutation>} mutation - The configure mutation.
 * @returns {string|null}
 */
function resolveInvalidConfigurationError(mutation) {
  if (!mutation.isError || isAlreadyConfiguredError(mutation.error)) {
    return null;
  }
  return mutation.error.body?.error || mutation.error.message;
}

function RuleReview({ rule, ruleIndex, warnings }) {
  return (
    <div className="mb-3">
      <pre className="bg-light p-3 border rounded mb-1">{JSON.stringify(rule, null, 2)}</pre>
      {warnings.length > 0 && (
        <ul className="list-unstyled">
          {warnings.map((message, index) => (
            <li key={index} className="text-warning-emphasis">
              <span className="badge text-bg-warning me-2">Warning</span>
              Rule #{ruleIndex + 1}: {message}
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

/**
 * The final review step: shows the built `{"rules": [...]}` configuration,
 * runs the client-side analysis pass (flags, never fixes, structural
 * problems) and submits the whole configuration in one
 * `POST /api/setup/configure` call.
 */
export default function ReviewScreen({ rules, onBack, onAlreadyConfigured }) {
  const mutation = useMutation({
    mutationFn: () => client.configure({ rules }),
    onError: (error) => {
      if (isAlreadyConfiguredError(error)) {
        onAlreadyConfigured();
      }
    },
  });

  const warningsByRule = groupWarningsByRule(analyzeRules(rules));
  const invalidConfigurationError = resolveInvalidConfigurationError(mutation);
  const submitDisabled = rules.length === 0 || mutation.isPending || mutation.isSuccess;

  return (
    <div className="container mt-4">
      <h2>Review configuration</h2>

      {rules.length === 0 && <p className="text-muted">No rules added yet.</p>}

      {rules.map((rule, ruleIndex) => (
        <RuleReview
          key={ruleIndex}
          rule={rule}
          ruleIndex={ruleIndex}
          warnings={warningsByRule[ruleIndex] || []}
        />
      ))}

      {invalidConfigurationError && (
        <div className="alert alert-danger" role="alert">
          {invalidConfigurationError}
        </div>
      )}

      {mutation.isSuccess && (
        <div className="alert alert-success" role="alert">
          Configuration submitted successfully.
        </div>
      )}

      <div className="d-flex gap-2">
        <button type="button" className="btn btn-secondary" onClick={onBack} disabled={mutation.isPending}>
          Back
        </button>
        <button
          type="button"
          className="btn btn-primary"
          onClick={() => mutation.mutate()}
          disabled={submitDisabled}
        >
          {mutation.isPending ? 'Submitting...' : 'Submit'}
        </button>
      </div>
    </div>
  );
}
