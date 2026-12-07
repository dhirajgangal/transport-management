import { createApiClient } from '@/api/client';
import { getActiveCompanyId } from '@/api/companyContext';
import { reportFeatureRefused } from '@/api/featureRefusal';
import { reportPeriodLocked } from '@/api/periodLock';
import { apiBaseUrl } from '@/config/env';
import { readToken } from '@/security/memoryStore';
import { secureStore } from '@/security/secureStore';
import { useConnectivityStore } from '@/stores/connectivityStore';

export const api = createApiClient({
  baseUrl: apiBaseUrl,
  getToken: () => readToken(secureStore),
  getCompanyId: () => getActiveCompanyId(),
  deviceOnline: () => useConnectivityStore.getState().online,
  onSuccess: () => useConnectivityStore.getState().markApiReachable(true),
  onFailure: (error) => {
    if (error.code === 'period_locked') reportPeriodLocked();
    if (error.kind === 'subscription') reportFeatureRefused();
    if (error.kind === 'offline') {
      useConnectivityStore.getState().setOnline(false);
      return;
    }
    if (error.kind === 'network' || error.kind === 'timeout' || error.kind === 'server') {
      useConnectivityStore.getState().markApiReachable(false);
    }
    // Session-ending 401 / account_inactive is handled inside the client via reportSessionExpired
    // with the request's identity generation. Ordinary 403, 409, 422 and network errors stay put.
  },
});
