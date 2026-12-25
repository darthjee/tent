import { useMutation } from '@tanstack/react-query';
import { SetupClient, SetupConfigureError } from '../clients/SetupClient';

const client = new SetupClient();

/**
 * Tells whether a configure failure means another request won the setup
 * lock race: both a `409` (truly concurrent) and a `404` (the winner
 * already deregistered the setup routes) mean the same thing to the
 * operator.
 *
 * @param {Error} error - The error thrown by `SetupClient#configure`.
 * @returns {boolean}
 */
function isAlreadyConfiguredError(error) {
  return error instanceof SetupConfigureError && (error.status === 409 || error.status === 404);
}

/**
 * The final review step: shows the built `{"rules": [...]}` configuration
 * and submits it in a single `POST /api/setup/configure` call.
 */
export default function ReviewScreen({ rules, onBack, onAlreadyConfigured }) {
  const mutation = useMutation({
    mutationFn: () => client.configure({ rules }),
    onSuccess: () => {},
    onError: (error) => {
      if (isAlreadyConfiguredError(error)) {
        onAlreadyConfigured();
      }
    },
  });

  const genericError = mutation.isError && !isAlreadyConfiguredError(mutation.error)
    ? mutation.error.body?.error || mutation.error.message
    : null;

  return (
    <div className="container mt-4">
      <h2>Review configuration</h2>

      <pre className="bg-light p-3 border rounded">{JSON.stringify({ rules }, null, 2)}</pre>

      {genericError && (
        <div className="alert alert-danger" role="alert">
          {genericError}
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
          disabled={mutation.isPending || mutation.isSuccess}
        >
          {mutation.isPending ? 'Submitting...' : 'Submit'}
        </button>
      </div>
    </div>
  );
}
