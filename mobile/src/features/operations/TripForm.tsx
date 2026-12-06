import { useOperationRequest } from '@/session/useOperationRequest';
import { useRef, useState } from 'react';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { shouldEndSession } from '@/api/errors';
import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppScreen } from '@/components/AppScreen';
import { ConfirmationDialog } from '@/components/ConfirmationDialog';
import { DateField } from '@/components/DateField';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { SectionHeader } from '@/components/SectionHeader';
import { SelectInput } from '@/components/SelectInput';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { showSuccess } from '@/components/Toast';
import { AppInput } from '@/components/AppInput';
import { AppText } from '@/components/AppText';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SubscriptionBlockedState } from '@/components/SubscriptionBlockedState';
import { loadDropdowns } from '@/features/masters/masterApi';
import {
  canManageTrips,
  correctionReasonRequired,
  mutationRefusedOffline,
  textOf,
  tripCreateAssignment,
  tripEditable,
} from '@/features/operations/contract';
import { loadTrip, readClassified } from '@/features/operations/operationsApi';
import { useUnsavedGuard } from '@/navigation/useUnsavedGuard';
import { OfflineEntryScreen } from '@/features/offline/OfflineEntryScreen';
import { useSyncStore } from '@/sync/syncStore';
import { useServerErrors } from '@/features/shared/useServerErrors';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { tenantKey } from '@/session/identityBoundary';
import { LocationSelect } from '@/features/operations/LocationSelect';
import { canManageMasters } from '@/features/masters/contract';
import { useTenantScope } from '@/session/useTenantScope';
import { useTheme } from '@/theme/ThemeProvider';
import { space } from '@/theme/tokens';

export function TripForm({ id }: { id: number | null }) {
  // A new trip opened without a connection is saved on the phone instead.
  const [offline] = useState(() => !useConnectivityStore.getState().online);
  const queueable = useSyncStore((state) => state.available === true && state.bootstrap !== null);
  return id === null && offline && queueable ? <OfflineEntryScreen action="newTrip" /> : <OnlineTripForm id={id} />;
}

function OnlineTripForm({ id }: { id: number | null }) {
  const mode = id === null ? 'create' : 'edit';
  const { t } = useTranslation();
  const router = useRouter();
  const { colors } = useTheme();
  const client = useQueryClient();
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const online = useConnectivityStore((state) => state.online);
  const manage = authenticated && canManageTrips(permissions);
  const canAddPlace = canManageMasters(role, permissions);
  const existing = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'trip', id, role),
    enabled: authenticated && mode === 'edit' && id !== null,
    queryFn: ({ signal }) => loadTrip(id as number, role, signal),
    retry: false,
  });
  const options = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'masters-dropdowns'),
    enabled: manage,
    queryFn: ({ signal }) => loadDropdowns(signal),
    retry: false,
  });
  const status = existing.data ? textOf(existing.data, 'status') : 'draft';
  const [vehicleId, setVehicleId] = useState('');
  const [driverId, setDriverId] = useState('');
  const [partyId, setPartyId] = useState('');
  const [originId, setOriginId] = useState('');
  const [destinationId, setDestinationId] = useState('');
  const [startDate, setStartDate] = useState('');
  const [endDate, setEndDate] = useState('');
  const [freight, setFreight] = useState('');
  const [loading, setLoading] = useState('');
  const [unloading, setUnloading] = useState('');
  const [notes, setNotes] = useState('');
  const [reason, setReason] = useState('');
  const [localError, setLocalError] = useState('');
  const [submitOperation, startNewOperation] = useOperationRequest();
  const seeded = existing.data;
  const [seededId, setSeededId] = useState<number | null>(null);
  if (seeded && seededId !== id) {
    setSeededId(id);
    setPartyId(textOf(seeded, 'party_id'));
    setOriginId(textOf(seeded, 'origin_location_id'));
    setDestinationId(textOf(seeded, 'destination_location_id'));
    setStartDate(textOf(seeded, 'planned_start_date'));
    setEndDate(textOf(seeded, 'planned_end_date'));
    setFreight(textOf(seeded, 'freight_amount'));
    setLoading(textOf(seeded, 'loading_details'));
    setUnloading(textOf(seeded, 'unloading_details'));
    setNotes(textOf(seeded, 'notes'));
  }

  const [confirmingDraft, setConfirmingDraft] = useState(false);
  const sending = useRef(false);
  const initial = (key: string) => (seeded ? textOf(seeded, key) : '');
  const editedExisting = mode === 'edit' && seededId !== null && (
    partyId !== initial('party_id') || originId !== initial('origin_location_id') || destinationId !== initial('destination_location_id')
    || startDate !== initial('planned_start_date') || endDate !== initial('planned_end_date') || freight !== initial('freight_amount')
    || loading !== initial('loading_details') || unloading !== initial('unloading_details') || notes !== initial('notes') || reason !== ''
  );
  const entered = [vehicleId, driverId, partyId, originId, destinationId, startDate, endDate, freight.trim(), loading, unloading, notes].some((value) => value !== '');
  const guard = useUnsavedGuard(mode === 'create' ? entered : editedExisting);
  const save = useMutation({
    mutationFn: async () => {
      const body: Record<string, string> = {};
      const assign = tripCreateAssignment(vehicleId, driverId);
      if (mode === 'create' && assign === 'both') {
        throw new Error('both');
      }
      if (mode === 'create') {
        if (vehicleId && driverId) {
          body.vehicle_id = vehicleId;
          body.driver_id = driverId;
        }
      }
      if (partyId) body.party_id = partyId;
      if (originId) body.origin_location_id = originId;
      if (destinationId) body.destination_location_id = destinationId;
      if (startDate) body.planned_start_date = startDate;
      if (endDate) body.planned_end_date = endDate;
      if (role !== 'driver' && freight.trim() !== '') body.freight_amount = freight.trim();
      if (loading) body.loading_details = loading;
      if (unloading) body.unloading_details = unloading;
      if (notes) body.notes = notes;
      if (mode === 'edit' && correctionReasonRequired(status)) {
        body.correction_reason = reason.trim();
      }
      if (mode === 'create') {
        return submitOperation({ method: 'POST', path: '/trips', body });
      }
      return api.request({ method: 'PATCH', path: `/trips/${id}`, body });
    },
    onSuccess: async () => {
      startNewOperation();
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'trips') });
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'trip', id) });
      showSuccess(t('ops.tripSaved'));
      guard.leave(() => router.back());
    },
    onSettled: () => {
      sending.current = false;
    },
  });

  const fieldError = useServerErrors(save.error, {
    planned_start_date: startDate, planned_end_date: endDate, freight_amount: freight, correction_reason: reason,
  });
  const header = {
    title: mode === 'create' ? t('ops.addTrip') : t('ops.editTrip'),
    subtitle: mode === 'edit' && existing.data ? textOf(existing.data, 'trip_number') || undefined : undefined,
    fallback: '/(app)/trips' as const,
    icon: 'trip' as const,
  };
  if (!manage) {
    return (
      <AppScreen header={header}>
        <PermissionDeniedState onBack={() => router.back()} />
      </AppScreen>
    );
  }
  if (mode === 'edit' && existing.isLoading) {
    return <AppScreen header={header}><SkeletonLoader variant="form" /></AppScreen>;
  }
  if (mode === 'edit' && existing.isError) {
    return <AppScreen header={header}><ErrorState onRetry={() => { void existing.refetch(); }} /></AppScreen>;
  }
  if (mode === 'edit' && existing.data && !tripEditable(status)) {
    return (
      <AppScreen header={header}>
        <EmptyState icon="trip" title={t('ops.verifiedLocked')} body={textOf(existing.data, 'trip_number')} />
      </AppScreen>
    );
  }

  const classified = readClassified(save.error);
  const subscription = classified?.kind === 'subscription';
  const toOptions = (rows: { id: number; label: string }[] | undefined) => (rows ?? []).map((item) => ({ id: String(item.id), label: item.label }));
  const places = toOptions(options.data?.locations);
  const message = localError
    || (save.error instanceof Error && save.error.message === 'both' ? t('ops.assignBoth') : '')
    || (classified && !shouldEndSession(classified) ? classified.message : '');

  const send = () => {
    if (sending.current) {
      return;
    }
    sending.current = true;
    save.mutate();
  };
  const submit = () => {
    setLocalError('');
    if (mutationRefusedOffline(online)) {
      setLocalError(t('ops.offline'));
      return;
    }
    if (mode === 'create' && tripCreateAssignment(vehicleId, driverId) === 'both') {
      setLocalError(t('ops.assignBoth'));
      return;
    }
    // The server accepts a blank draft, so ask before creating one by accident.
    if (mode === 'create' && !entered) {
      setConfirmingDraft(true);
      return;
    }
    send();
  };

  return (
    <AppScreen
      art="freight"
      scroll
      header={header}
      footer={
        <>
          {message ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{message}</AppText> : null}
          <AppButton label={t('ops.save')} trailing="›" loading={save.isPending} onPress={submit} />
        </>
      }
    >
      {subscription ? <SubscriptionBlockedState code={classified?.code} /> : null}
      {options.isError ? <ErrorState onRetry={() => { void options.refetch(); }} /> : null}
      {mode === 'create' ? (
        <>
          <SectionHeader title={t('ops.assignment')} subtitle={t('ops.assignBoth')} />
          <AppCard style={{ gap: space.lg }}>
            <SelectInput required={Boolean(driverId)} searchable label={t('ops.vehicle')} value={vehicleId} onChange={setVehicleId} options={toOptions(options.data?.vehicles)} />
            <SelectInput required={Boolean(vehicleId)} searchable label={t('ops.driver')} value={driverId} onChange={setDriverId} options={toOptions(options.data?.drivers)} />
          </AppCard>
        </>
      ) : null}
      <SectionHeader title={t('ops.routeSection')} />
      <AppCard style={{ gap: space.lg }}>
        <SelectInput searchable label={t('ops.party')} value={partyId} onChange={setPartyId} options={toOptions(options.data?.parties)} />
        <LocationSelect label={t('ops.origin')} value={originId} onChange={setOriginId} fallback={places} canAdd={canAddPlace} />
        <LocationSelect label={t('ops.destination')} value={destinationId} onChange={setDestinationId} fallback={places} canAdd={canAddPlace} />
        <DateField label={t('ops.startDate')} value={startDate} onChange={setStartDate} error={fieldError('planned_start_date')} />
        <DateField label={t('ops.endDate')} value={endDate} onChange={setEndDate} error={fieldError('planned_end_date')} />
        {role !== 'driver' ? (
          <AppInput label={t('ops.freight')} value={freight} onChangeText={setFreight} keyboardType="decimal-pad" autoCapitalize="none" error={fieldError('freight_amount')} />
        ) : null}
      </AppCard>
      <SectionHeader title={t('ops.detailsSection')} />
      <AppCard style={{ gap: space.lg }}>
        <AppInput label={t('ops.loading')} value={loading} onChangeText={setLoading} />
        <AppInput label={t('ops.unloading')} value={unloading} onChangeText={setUnloading} />
        <AppInput label={t('ops.notes')} value={notes} onChangeText={setNotes} multiline />
        {mode === 'edit' && correctionReasonRequired(status) ? (
          <AppInput label={t('ops.correction')} value={reason} onChangeText={setReason} error={fieldError('correction_reason')} />
        ) : null}
      </AppCard>
      <ConfirmationDialog
        visible={confirmingDraft}
        title={t('ops.emptyDraftTitle')}
        body={t('ops.emptyDraftBody')}
        confirmLabel={t('ops.saveDraft')}
        cancelLabel={t('common.keepEditing')}
        onCancel={() => setConfirmingDraft(false)}
        onConfirm={() => {
          setConfirmingDraft(false);
          send();
        }}
      />
      {guard.dialog}
    </AppScreen>
  );
}
