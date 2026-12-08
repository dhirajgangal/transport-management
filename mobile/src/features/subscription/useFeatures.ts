import { useQuery } from '@tanstack/react-query';

import { api } from '@/api/runtime';
import { saasApi } from '@/api/saas';
import { heldFeatures, holdsAny, screenAllowed } from '@/features/subscription/features';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useSyncStore } from '@/sync/syncStore';

/** How soon a change made by TransportPro reaches an app left open. A refusal refreshes at once. */
const REFRESH_MS = 60_000;

/**
 * The company's current features. Offline, the copy saved with the offline form choices is used;
 * what is not known is offered, and the server still decides.
 */
export function useFeatures() {
  const { userId, companyId, authenticated } = useTenantScope();
  const saved = useSyncStore((state) => state.bootstrap?.subscription);
  const current = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'entitlements'),
    enabled: authenticated,
    queryFn: () => saasApi.entitlements(api),
    refetchInterval: REFRESH_MS,
    staleTime: 15_000,
  });
  const held = heldFeatures(current.data ?? saved);
  return {
    held,
    /** False only until the first answer: a screen waits before asking for something restricted. */
    ready: current.isFetched || saved !== undefined,
    has: (...codes: string[]) => holdsAny(held, codes),
    allows: (path: string) => screenAllowed(held, path),
  };
}
