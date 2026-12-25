import { useQuery } from '@tanstack/react-query';
import { SetupClient } from '../clients/SetupClient';
import { resolveSetupView } from '../lib/setupStatusView';
import Wizard from './Wizard';

const client = new SetupClient();

/**
 * Wizard shell.
 *
 * Checks `GET /api/setup/status` exactly once on mount (no polling, no
 * refetch after mount) and only ever renders the wizard when Tent is not
 * yet configured. Once configured, the setup-only rules are no longer
 * registered server-side, so this component renders nothing.
 */
export default function App() {
  const { data, isLoading, isError } = useQuery({
    queryKey: ['setup-status'],
    queryFn: () => client.status(),
    refetchOnMount: false,
    refetchOnWindowFocus: false,
    refetchOnReconnect: false,
    retry: false,
  });

  const view = resolveSetupView({ isLoading, isError, data });

  if (view === 'loading' || view === 'configured') {
    return null;
  }

  if (view === 'error') {
    return (
      <div className="container mt-4">
        <div className="alert alert-danger" role="alert">
          Unable to reach Tent. Please reload the page once the service is reachable.
        </div>
      </div>
    );
  }

  return <Wizard />;
}
