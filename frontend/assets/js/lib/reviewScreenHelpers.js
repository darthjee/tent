import { SetupConfigureError } from '../clients/SetupClient.js';

/**
 * Pure helpers backing `ReviewScreen`, kept in a plain (non-JSX) module so
 * they can be imported directly by Jasmine specs without a JSX transform.
 */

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
 * @param {{isError: boolean, error: Error}} mutation - The configure mutation.
 * @returns {string|null}
 */
function resolveInvalidConfigurationError(mutation) {
  if (!mutation.isError || isAlreadyConfiguredError(mutation.error)) {
    return null;
  }
  return mutation.error.body?.error || mutation.error.message;
}

/**
 * Returns the per-rule errors of a failed submission as display lines, with
 * the zero-based `rule` index shown one-based.
 *
 * @param {{isError: boolean, error: Error}} mutation - The configure mutation.
 * @returns {string[]} `Rule #<n>: <message>` lines, empty when there are no `details`.
 */
function resolveErrorDetails(mutation) {
  const details = mutation.isError ? mutation.error.body?.details : null;
  if (!Array.isArray(details)) {
    return [];
  }
  return details.map(({ rule, message }) => `Rule #${rule + 1}: ${message}`);
}

/**
 * Tells whether the submit control should be disabled: the zero-rules
 * guard, plus the mutation's own in-flight/already-succeeded states.
 *
 * @param {Array}                                        rules    - The wizard's in-memory `rules` array.
 * @param {{isPending: boolean, isSuccess: boolean}}     mutation - The configure mutation.
 * @returns {boolean}
 */
function isSubmitDisabled(rules, mutation) {
  return rules.length === 0 || mutation.isPending || mutation.isSuccess;
}

export {
  isAlreadyConfiguredError,
  groupWarningsByRule,
  resolveInvalidConfigurationError,
  resolveErrorDetails,
  isSubmitDisabled,
};
