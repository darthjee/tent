import { useMutation } from '@tanstack/react-query';
import { SetupClient } from '../clients/SetupClient';
import { analyzeRules } from '../lib/analyzeRules';
import {
  isAlreadyConfiguredError,
  groupWarningsByRule,
  resolveInvalidConfigurationError,
  resolveErrorDetails,
  isSubmitDisabled,
} from '../lib/reviewScreenHelpers';

const client = new SetupClient();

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

function SubmissionError({ message, details }) {
  return (
    <div className="alert alert-danger" role="alert">
      {details.length === 0 ? message : (
        <ul className="list-unstyled mb-0">
          {details.map((line, index) => <li key={index}>{line}</li>)}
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
  const errorDetails = resolveErrorDetails(mutation);
  const submitDisabled = isSubmitDisabled(rules, mutation);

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
        <SubmissionError message={invalidConfigurationError} details={errorDetails} />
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
