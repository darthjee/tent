/**
 * Terminal screen shown when another request has already won the setup
 * lock race (`409 already_configured` or `404`, once the winner has
 * deregistered the setup routes). There is no retry affordance: retrying
 * cannot change the outcome.
 */
export default function AlreadyConfiguredScreen() {
  return (
    <div className="container mt-4">
      <div className="alert alert-warning" role="alert">
        Tent has already been configured.
      </div>
    </div>
  );
}
