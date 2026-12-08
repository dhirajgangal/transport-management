import { useState } from 'react';
import { View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { ConfirmationDialog } from '@/components/ConfirmationDialog';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { InfoNote } from '@/components/InfoNote';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { StatusBadge } from '@/components/StatusBadge';
import { showSuccess } from '@/components/Toast';
import { AttachmentField } from '@/features/documents/AttachmentField';
import { sharePrivateFile, type PickedDocument } from '@/features/documents/privateFile';
import { useUploadOnce } from '@/features/documents/useUploadOnce';
import { collectionOf } from '@/features/masters/contract';
import { canReadTrips, mutationRefusedOffline, textOf } from '@/features/operations/contract';
import { readClassified } from '@/features/operations/operationsApi';
import { tenantKey } from '@/session/identityBoundary';
import { useOperationRequest } from '@/session/useOperationRequest';
import { useTenantScope } from '@/session/useTenantScope';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { useTheme } from '@/theme/ThemeProvider';
import { space } from '@/theme/tokens';

type Row = Record<string, unknown>;
const stopKey = { load: 'ops.stopLoad', unload: 'ops.stopUnload', other: 'ops.stopOther' } as const;

/**
 * The halts of one trip. Arrival, completion and delivery photos are recorded here when the server
 * allows it (a driver only on their own trip in progress). Adding or changing a stop stays with the office.
 */
export function RouteStopsScreen({ tripId }: { tripId: number }) {
  const { t } = useTranslation();
  const router = useRouter();
  const { userId, companyId, permissions, authenticated } = useTenantScope();
  const allowed = canReadTrips(permissions);
  const key = tenantKey({ userId, companyId }, 'trip-stops', tripId, 'progress');
  const stops = useQuery({
    queryKey: key,
    enabled: authenticated && allowed,
    queryFn: async ({ signal }) => (await api.request<Row>({ method: 'GET', path: `/trips/${tripId}/stops`, signal })).data,
    retry: false,
  });
  const header = { title: t('stops.title'), subtitle: t('sync.tripNumber', { id: tripId }), icon: 'trip' as const, fallback: `/(app)/trips/${tripId}` as const };
  if (!allowed) return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  const rows = [...collectionOf(stops.data ?? {}, 'stops')].sort((a, b) => Number(a.sequence) - Number(b.sequence));
  const canRecord = stops.data?.can_record_progress === true;
  return (
    <AppScreen scroll header={header}>
      {stops.isLoading ? <SkeletonLoader rows={3} /> : null}
      {stops.isError ? <ErrorState onRetry={() => { void stops.refetch(); }} /> : null}
      {stops.isSuccess && rows.length === 0 ? <EmptyState scene="trips" title={t('ops.noStops')} body={t('stops.note')} /> : null}
      {rows.map((stop) => <StopCard key={textOf(stop, 'id')} tripId={tripId} stop={stop} canRecord={canRecord} queryKey={key} />)}
      <InfoNote text={t(canRecord ? 'stops.recordNote' : 'stops.note')} />
    </AppScreen>
  );
}

function StopCard({ tripId, stop, canRecord, queryKey }: { tripId: number; stop: Row; canRecord: boolean; queryKey: readonly unknown[] }) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const client = useQueryClient();
  const locale = usePreferenceStore((state) => state.locale);
  const online = useConnectivityStore((state) => state.online);
  const [photo, setPhoto] = useState<PickedDocument | null>(null);
  // Saving waits until the chosen photo or file has been read.
  const [reading, setReading] = useState(false);
  const [confirming, setConfirming] = useState<'arrive' | 'complete' | null>(null);
  const [notice, setNotice] = useState('');
  const [submit, startNew] = useOperationRequest();
  const [upload, forget] = useUploadOnce();
  const id = textOf(stop, 'id');
  const base = `/trips/${tripId}/stops/${id}`;
  const arrived = textOf(stop, 'arrived_at');
  const completed = textOf(stop, 'departed_at');
  const evidence = collectionOf(stop, 'evidence');
  const kind = textOf(stop, 'stop_type') as keyof typeof stopKey;
  const name = `${textOf(stop, 'sequence')}. ${textOf(stop, 'location_name_snapshot') || '—'}`;
  const at = (value: string) => new Intl.DateTimeFormat(`${locale}-IN`, { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Kolkata' }).format(new Date(value));
  const refresh = () => client.invalidateQueries({ queryKey });

  const record = useMutation({
    mutationFn: (action: 'arrive' | 'complete') => submit({ method: 'POST', path: `${base}/progress`, body: { action } }),
    onSuccess: async () => {
      startNew();
      showSuccess(t('common.saved'));
      await refresh();
    },
  });
  const send = useMutation({
    mutationFn: (file: PickedDocument) => upload(`${base}/evidence`, file, {}),
    onSuccess: async () => {
      forget();
      setPhoto(null);
      showSuccess(t('common.saved'));
      await refresh();
    },
  });
  const guarded = (run: () => void) => {
    if (mutationRefusedOffline(online)) return setNotice(t('ops.offline'));
    setNotice('');
    run();
  };
  const failure = notice || readClassified(record.error ?? send.error)?.message;
  const state = completed ? 'stops.completed' : arrived ? 'stops.arrived' : 'stops.pending';

  return (
    <AppCard style={{ gap: space.sm }}>
      <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: space.sm }}>
        <AppText weight="semibold" style={{ flex: 1 }}>{name}</AppText>
        <StatusBadge label={t(state)} tone={completed ? 'success' : arrived ? 'warning' : 'neutral'} />
      </View>
      <AppText muted>{[stopKey[kind] ? t(stopKey[kind]) : kind, textOf(stop, 'address')].filter(Boolean).join(' · ')}</AppText>
      {arrived ? <AppText>{`${t('stops.arrivedAt')}: ${at(arrived)}`}</AppText> : null}
      {completed ? <AppText>{`${t('stops.completedAt')}: ${at(completed)}`}</AppText> : null}
      {evidence.map((file, index) => (
        <AppButton
          key={textOf(file, 'id')}
          label={t('stops.viewEvidence', { number: index + 1 })}
          variant="ghost"
          onPress={() => { void sharePrivateFile(Number(file.id), `${base}/evidence/${textOf(file, 'id')}`, textOf(file, 'extension')).catch(() => setNotice(t('error.title'))); }}
        />
      ))}
      {canRecord && !arrived ? <AppButton label={t('stops.markArrived')} loading={record.isPending} onPress={() => guarded(() => setConfirming('arrive'))} /> : null}
      {canRecord && arrived && !completed ? <AppButton label={t(kind === 'unload' ? 'stops.markUnloaded' : kind === 'load' ? 'stops.markLoaded' : 'stops.markCompleted')} loading={record.isPending} onPress={() => guarded(() => setConfirming('complete'))} /> : null}
      {canRecord && arrived ? (
        <>
          <AppText weight="semibold">{t('stops.evidence')}</AppText>
          <AttachmentField file={photo} onChange={setPhoto} onBusyChange={setReading} cameraLabel={t('stops.takePhoto')} pickLabel={t('stops.chooseFile')} />
          {photo ? <AppButton label={t('stops.saveEvidence')} variant="secondary" loading={send.isPending || reading} onPress={() => guarded(() => { if (!send.isPending) send.mutate(photo); })} /> : null}
        </>
      ) : null}
      {failure ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{failure}</AppText> : null}
      <ConfirmationDialog
        visible={confirming !== null}
        title={t(confirming === 'complete' ? 'stops.markCompleted' : 'stops.markArrived')}
        body={t('stops.confirmBody')}
        rows={[{ label: t('ops.stopPlace'), value: name }]}
        confirmLabel={t(confirming === 'complete' ? 'stops.markCompleted' : 'stops.markArrived')}
        onCancel={() => setConfirming(null)}
        onConfirm={() => {
          const action = confirming;
          setConfirming(null);
          if (action && !record.isPending) record.mutate(action);
        }}
      />
    </AppCard>
  );
}
