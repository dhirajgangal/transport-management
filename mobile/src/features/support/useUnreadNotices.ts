import { useQuery } from '@tanstack/react-query';

import { api } from '@/api/runtime';
import { saasApi } from '@/api/saas';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';

/**
 * The server's unread notice count, read through the notices screen's own cache so both agree.
 * Zero until the server has answered, and always for a driver, whom the server refuses notices.
 */
export function useUnreadNotices(): number {
  const { userId, companyId, role, authenticated } = useTenantScope();
  const notices = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'notifications'),
    enabled: authenticated && role !== 'driver',
    queryFn: () => saasApi.notices(api),
    refetchInterval: 60_000,
  });
  return role === 'driver' ? 0 : (notices.data?.unread_count ?? 0);
}
