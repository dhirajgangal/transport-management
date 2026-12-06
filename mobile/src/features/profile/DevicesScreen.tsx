import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { ConfirmationDialog } from '@/components/ConfirmationDialog';
import { showError, showSuccess } from '@/components/Toast';
import { ErrorState } from '@/components/ErrorState';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { StatusBadge } from '@/components/StatusBadge';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { space } from '@/theme/tokens';
import { formatBusinessDate } from '@/utils/money';

type Device = { id: number; device_name: string | null; platform: string | null; is_current: boolean; last_used_at: string | null; created_at: string | null };

/** The user's own signed-in phones. This one signs out through Log out, which guards unsent entries. */
export function DevicesScreen() {
  const { t } = useTranslation();
  const client = useQueryClient();
  const locale = usePreferenceStore((state) => state.locale);
  const { userId, companyId, authenticated } = useTenantScope();
  const key = tenantKey({ userId, companyId }, 'devices');
  const [ending, setEnding] = useState<Device | null>(null);
  const devices = useQuery({ queryKey: key, enabled: authenticated, retry: false, refetchOnMount: 'always', queryFn: () => api.request<{ devices: Device[] }>({ method: 'GET', path: '/auth/mobile/devices' }).then((result) => result.data.devices) });
  const revoke = useMutation({
    mutationFn: (id: number) => api.request({ method: 'DELETE', path: `/auth/mobile/devices/${id}` }),
    onSuccess: () => showSuccess(t('devices.signedOut', { defaultValue: t('common.saved') })),
    onError: () => showError(t('devices.failed')),
    onSettled: () => client.invalidateQueries({ queryKey: key }),
  });
  const label = (device: Device) => [device.device_name, device.platform].filter(Boolean).join(' · ') || t('profile.devices');
  const when = (device: Device) => t(device.last_used_at ? 'devices.lastUsed' : 'devices.signedIn', { date: formatBusinessDate(device.last_used_at ?? device.created_at, locale) });
  return (
    <AppScreen scroll header={{ title: t('profile.devices'), fallback: '/(app)/more', icon: 'shield' }}>
      {devices.isLoading ? <SkeletonLoader rows={3} /> : null}
      {devices.isError ? <ErrorState onRetry={() => void devices.refetch()} /> : null}
      {revoke.isError ? <AppText accessibilityLiveRegion="polite">{t('devices.failed')}</AppText> : null}
      {devices.data?.map((device) => (
        <AppCard key={device.id} style={{ gap: space.sm }}>
          <AppText weight="semibold">{label(device)}</AppText>
          <AppText variant="caption" muted>{when(device)}</AppText>
          {device.is_current ? <StatusBadge label={t('devices.current')} tone="success" /> : <AppButton label={t('devices.signOut')} variant="secondary" loading={revoke.isPending && revoke.variables === device.id} onPress={() => setEnding(device)} />}
        </AppCard>
      ))}
      <ConfirmationDialog
        visible={ending !== null}
        title={t('devices.signOut')}
        body={t('devices.signOutNote')}
        tone="danger"
        rows={ending ? [{ label: label(ending), value: when(ending) }] : []}
        onCancel={() => setEnding(null)}
        onConfirm={() => { if (ending) revoke.mutate(ending.id); setEnding(null); }}
      />
    </AppScreen>
  );
}
