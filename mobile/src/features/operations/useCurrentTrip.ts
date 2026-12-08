import { useQuery } from '@tanstack/react-query';

import { textOf } from '@/features/operations/contract';
import { loadTrips } from '@/features/operations/operationsApi';
import { tripRoute } from '@/features/operations/tripPresentation';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';

export type CurrentTrip = { id: string; vehicleId: string; label: string; vehicle: string };

/**
 * The trip on the road, only when there is exactly one to mean: the driver's own, or the one running
 * on the chosen vehicle. The server scopes a driver to their own trips.
 */
export function useCurrentTrip(vehicleId?: string): CurrentTrip | null {
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const enabled = authenticated && permissions.some((item) => item.startsWith('trips.')) && (role === 'driver' || Boolean(vehicleId));
  const running = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'trips', 'current', role, role === 'driver' ? '' : vehicleId),
    enabled,
    queryFn: ({ signal }) => loadTrips({ page: 1, status: 'in_progress', role, vehicleId: role === 'driver' ? undefined : vehicleId }, signal),
    retry: false,
  });
  const items = enabled ? running.data?.items ?? [] : [];
  if (items.length !== 1 || (running.data?.total ?? 1) > 1) {
    return null;
  }
  const trip = items[0];
  const id = textOf(trip, 'id');
  return {
    id,
    vehicleId: textOf(trip, 'vehicle_id'),
    vehicle: textOf(trip, 'vehicle_registration_snapshot'),
    label: [textOf(trip, 'trip_number') || `#${id}`, tripRoute(trip)].filter(Boolean).join(' · '),
  };
}
