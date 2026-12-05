import { useEffect } from 'react';
import { AppState } from 'react-native';

import { reconcileTracking } from '@/gps/tracking';
import { useTenantScope } from '@/session/useTenantScope';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { useSyncStore } from '@/sync/syncStore';

const RETRY_MS = 60000;

/**
 * Syncs when the signed-in company changes, the connection returns, or the app comes back to the
 * front. While entries are waiting it also tries once a minute (the network can be up with the API down).
 */
/** Queued entries first, so a trip finished offline is on the server before tracking is checked. */
const run = () => {
  void useSyncStore.getState().sync().catch(() => undefined).then(() => reconcileTracking()).catch(() => undefined);
};

export function useAutoSync(): void {
  const { userId, companyId, authenticated } = useTenantScope();
  const online = useConnectivityStore((state) => state.online);
  useEffect(() => {
    run();
    if (!authenticated || !online) return;
    const subscription = AppState.addEventListener('change', (next) => {
      if (next === 'active') run();
    });
    const timer = setInterval(() => {
      if (useSyncStore.getState().queue.some((row) => row.state === 'pending')) run();
      else void reconcileTracking().catch(() => undefined);
    }, RETRY_MS);
    return () => {
      subscription.remove();
      clearInterval(timer);
    };
  }, [authenticated, companyId, online, userId]);
}
