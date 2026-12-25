import { useState } from 'react';
import RuleForm from './RuleForm';
import ReviewScreen from './ReviewScreen';

/**
 * Holds the wizard's single in-memory configuration state, shaped exactly
 * like `{"rules": [...]}`. Nothing here is ever written to `localStorage`
 * or `sessionStorage`: a closed tab or a refresh restarts the flow from the
 * first screen.
 *
 * Step transitions are plain local state (`'add-rule' | 'review' |
 * 'already-configured'`) — there is no router.
 */
export default function Wizard() {
  const [rules, setRules] = useState([]);
  const [step, setStep] = useState('add-rule');

  const addRule = (rule) => setRules((previous) => [...previous, rule]);

  const updateRule = (index, rule) => {
    setRules((previous) => previous.map((existing, i) => (i === index ? rule : existing)));
  };

  const removeRule = (index) => {
    setRules((previous) => previous.filter((_, i) => i !== index));
  };

  if (step === 'already-configured') {
    return (
      <div className="container mt-4">
        <div className="alert alert-warning" role="alert">
          Tent has already been configured.
        </div>
      </div>
    );
  }

  if (step === 'review') {
    return (
      <ReviewScreen
        rules={rules}
        onBack={() => setStep('add-rule')}
        onAlreadyConfigured={() => setStep('already-configured')}
      />
    );
  }

  return (
    <RuleForm
      rules={rules}
      onAddRule={addRule}
      onUpdateRule={updateRule}
      onRemoveRule={removeRule}
      onReview={() => setStep('review')}
    />
  );
}
