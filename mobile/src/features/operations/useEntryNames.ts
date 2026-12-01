import { useQuery } from '@tanstack/react-query';

import { loadDropdowns } from '@/features/masters/masterApi';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';

/**
 * Vehicle, pump and category names for entry rows, from the same dropdown list the forms use. The
 * server decides what is in it: a driver receives pumps and trip categories, and no vehicle list.
 */
export function useEntryNames(allowed: boolean): (collection: string, id: unknown) => string {
  const { userId, companyId, authenticated } = useTenantScope();
  const options = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'masters-dropdowns'),
    enabled: allowed && authenticated,
    queryFn: ({ signal }) => loadDropdowns(signal),
    retry: false,
  });
  return (collection, id) => options.data?.[collection]?.find((item) => item.id === Number(id))?.label ?? '';
}
