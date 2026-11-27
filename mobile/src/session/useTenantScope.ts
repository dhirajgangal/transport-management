import { useSessionStore } from '@/stores/sessionStore';

const noPermissions: string[] = [];

/**
 * Verified user and company for tenant query keys.
 * Re-renders when the session changes so protected screens drop old data after
 * logout, expiry or company switch (which also clear the authenticated query cache).
 */
export function useTenantScope(): {
  userId: number | null;
  companyId: number | null;
  role: string;
  permissions: string[];
  authenticated: boolean;
} {
  const userId = useSessionStore((state) => state.user?.id ?? null);
  const companyId = useSessionStore((state) => state.active?.company.id ?? null);
  const role = useSessionStore((state) => state.active?.role ?? '');
  const permissions = useSessionStore((state) => state.active?.permissions ?? noPermissions);
  const coherent = useSessionStore((state) => state.sessionCoherent);
  return {
    userId,
    companyId,
    role,
    permissions,
    authenticated: coherent && userId !== null && companyId !== null,
  };
}
