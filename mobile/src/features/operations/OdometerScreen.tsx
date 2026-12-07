import { useState } from 'react';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useQuery } from '@tanstack/react-query';

import { InfoNote } from '@/components/InfoNote';
import { useFeatures } from '@/features/subscription/useFeatures';
import { ODOMETER_FEATURES } from '@/features/subscription/features';
import { AppButton } from '@/components/AppButton';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { ErrorState } from '@/components/ErrorState';
import { ListGroup, ListItem } from '@/components/ListItem';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { loadRows } from '@/features/accounting/accountingApi';
import { readableDate } from '@/features/masters/presentation';
import { textOf } from '@/features/operations/contract';
import { ActionSheet, type SheetAction } from '@/features/shared/ActionSheet';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { usePreferenceStore } from '@/stores/preferenceStore';

/** A vehicle's odometer history, for owners and office staff. */
export function OdometerScreen({ vehicleId }: { vehicleId: number }) {
  const { t } = useTranslation();
  const router = useRouter();
  const locale = usePreferenceStore((state) => state.locale);
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const allowed = authenticated && role !== 'driver';
  const features = useFeatures();
  const permitted = permissions.includes('trips.manage') || permissions.includes('diesel.manage');
  const mayRecord = permitted && features.has(...ODOMETER_FEATURES);
  const [action, setAction] = useState<SheetAction | null>(null);
  const logs = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'odometer', vehicleId),
    enabled: allowed,
    queryFn: ({ signal }) => loadRows(`/vehicles/${vehicleId}/odometer-logs`, 'odometer_logs', signal),
    retry: false,
  });
  const header = { title: t('odometer.title'), fallback: '/(app)/vehicles' as const, icon: 'vehicles' as const };
  if (!allowed) {
    return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  }
  return (
    <AppScreen
      scroll
      header={header}
      footer={mayRecord ? <AppButton label={t('odometer.add')} onPress={() => setAction({
        title: t('odometer.add'), path: `/vehicles/${vehicleId}/odometer-logs`,
        fields: [{ key: 'reading', label: t('ops.odometer'), type: 'amount', money: false }],
      })} /> : permitted ? <InfoNote text={t('subscription.featureOff')} /> : undefined}
    >
      {logs.isLoading ? <SkeletonLoader rows={3} /> : null}
      {logs.isError ? <ErrorState onRetry={() => { void logs.refetch(); }} /> : null}
      {logs.data?.length === 0 ? <AppText muted>{t('odometer.none')}</AppText> : null}
      {logs.data && logs.data.length > 0 ? (
        <ListGroup>
          {logs.data.map((row) => (
            <ListItem key={String(row.id)} icon="vehicles" title={`${textOf(row, 'reading')} km`} subtitle={readableDate(textOf(row, 'recorded_at').slice(0, 10), locale)} />
          ))}
        </ListGroup>
      ) : null}
      <ActionSheet action={action} onClose={() => setAction(null)} onDone={() => logs.refetch()} />
    </AppScreen>
  );
}
