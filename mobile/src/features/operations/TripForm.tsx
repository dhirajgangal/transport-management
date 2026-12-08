import { useOperationRequest } from '@/session/useOperationRequest';
import { useRef, useState } from 'react';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { shouldEndSession, type ClassifiedError } from '@/api/errors';
import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppScreen } from '@/components/AppScreen';
import { ConfirmationDialog } from '@/components/ConfirmationDialog';
import { DateField } from '@/components/DateField';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { FactRows } from '@/components/FactRows';
import { MoreSection } from '@/components/MoreSection';
import { StepFooter, StepProgress, useSteps } from '@/components/Steps';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { formatBusinessDate, formatInr } from '@/utils/money';
import { SelectInput } from '@/components/SelectInput';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { showSuccess } from '@/components/Toast';
import { AppInput } from '@/components/AppInput';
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
import { problemText } from '@/features/shared/problem';
import { isAmount, typedNumber } from '@/utils/typedNumber';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { tenantKey } from '@/session/identityBoundary';
import { LocationSelect } from '@/features/operations/LocationSelect';
import { canManageMasters } from '@/features/masters/contract';
import { useTenantScope } from '@/session/useTenantScope';
import { space } from '@/theme/tokens';

/** Which of the four pages holds each field the server may refuse, in the order the form shows them. */
const FIELD_PAGES: Record<string, number> = {
  vehicle_id: 0, driver_id: 0,
  origin_location_id: 1, destination_location_id: 1, planned_start_date: 1, planned_end_date: 1, odometer_start: 1, odometer_end: 1,
  party_id: 2, freight_amount: 2, loading_details: 2, unloading_details: 2, notes: 2,
  correction_reason: 3,
};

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
  const client = useQueryClient();
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const online = useConnectivityStore((state) => state.online);
  const locale = usePreferenceStore((state) => state.locale);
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
    // The review step names every choice from this list, so a passing network hiccup is retried.
    retry: 2,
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
  const [odometerStart, setOdometerStart] = useState('');
  const [odometerEnd, setOdometerEnd] = useState('');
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
    setOdometerStart(textOf(seeded, 'odometer_start'));
    setOdometerEnd(textOf(seeded, 'odometer_end'));
  }

  const [confirmingDraft, setConfirmingDraft] = useState(false);
  const [confirmingLink, setConfirmingLink] = useState(false);
  const sending = useRef(false);
  const initial = (key: string) => (seeded ? textOf(seeded, key) : '');
  const editedExisting = mode === 'edit' && seededId !== null && (
    partyId !== initial('party_id') || originId !== initial('origin_location_id') || destinationId !== initial('destination_location_id')
    || startDate !== initial('planned_start_date') || endDate !== initial('planned_end_date') || freight !== initial('freight_amount')
    || loading !== initial('loading_details') || unloading !== initial('unloading_details') || notes !== initial('notes') || reason !== ''
    || odometerStart !== initial('odometer_start') || odometerEnd !== initial('odometer_end')
  );
  // Meter readings already recorded can be corrected until the trip is verified.
  const meter = mode === 'edit' && correctionReasonRequired(status);
  const steps = useSteps(mode === 'create' ? 4 : 3);
  const titles = [
    ...(mode === 'create' ? [t('steps.vehicleDriver')] : []),
    t('steps.routeDates'),
    t('steps.freightLoad'),
    t('steps.review'),
  ];
  // The review step is last; the steps before it keep the same order when editing.
  const page = mode === 'create' ? steps.step : steps.step + 1;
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
      if (role !== 'driver' && freight.trim() !== '') body.freight_amount = typedNumber(freight.trim());
      if (loading) body.loading_details = loading;
      if (unloading) body.unloading_details = unloading;
      if (notes) body.notes = notes;
      if (mode === 'edit' && correctionReasonRequired(status)) {
        body.correction_reason = reason.trim();
        if (odometerStart.trim() !== initial('odometer_start')) body.odometer_start = odometerStart.trim();
        if (status === 'completed' && odometerEnd.trim() !== initial('odometer_end')) body.odometer_end = odometerEnd.trim();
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
    onError: (failure) => {
      // Open the page that holds the first refused field; everything typed stays.
      const refused = (failure as Partial<ClassifiedError>).fieldErrors ?? {};
      const field = Object.keys(FIELD_PAGES).find((name) => name in refused);
      if (field) steps.goTo(mode === 'create' ? FIELD_PAGES[field] : FIELD_PAGES[field] - 1);
    },
    onSettled: () => {
      sending.current = false;
    },
  });
  // The existing "link driver to vehicle" action, offered where the trip was refused for want of it.
  const link = useMutation({
    mutationFn: () => api.request({ method: 'POST', path: `/vehicles/${vehicleId}/assign-driver`, body: { driver_id: Number(driverId) } }),
    onSuccess: async () => {
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'vehicle-assignments') });
      send();
    },
  });

  const fieldError = useServerErrors(save.error, {
    vehicle_id: vehicleId, driver_id: `${vehicleId}|${driverId}`, party_id: partyId,
    origin_location_id: originId, destination_location_id: destinationId,
    planned_start_date: startDate, planned_end_date: endDate, odometer_start: odometerStart, odometer_end: odometerEnd,
    freight_amount: freight, loading_details: loading, unloading_details: unloading, notes, correction_reason: reason,
  });
  const labels: Record<string, string> = {
    vehicle_id: t('ops.vehicle'), driver_id: t('ops.driver'),
    origin_location_id: t('ops.origin'), destination_location_id: t('ops.destination'),
    planned_start_date: t('ops.startDate'), planned_end_date: t('ops.endDate'),
    odometer_start: t('ops.odometerStart'), odometer_end: t('ops.odometerEnd'),
    party_id: t('ops.party'), freight_amount: t('ops.freight'),
    loading_details: t('ops.loading'), unloading_details: t('ops.unloading'), notes: t('ops.notes'),
    correction_reason: t('ops.correction'),
  };
  const freightProblem = role !== 'driver' && freight.trim() !== '' && !isAmount(freight) ? t('apiError.fieldNumber') : undefined;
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
    || (classified && !shouldEndSession(classified) ? problemText(classified, labels, fieldError) : '')
    || (link.error ? readClassified(link.error)?.message ?? '' : '');
  const needsLink = mode === 'create' && canAddPlace && Boolean(fieldError('driver_id'))
    && (classified?.code === 'driver_not_linked' || classified?.code === 'assignment_conflict');

  const send = () => {
    if (sending.current) {
      return;
    }
    sending.current = true;
    link.reset();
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
    if (freightProblem) {
      setLocalError(`${t('ops.freight')}: ${freightProblem}`);
      steps.goTo(mode === 'create' ? 2 : 1);
      return;
    }
    // The server accepts a blank draft, so ask before creating one by accident.
    if (mode === 'create' && !entered) {
      setConfirmingDraft(true);
      return;
    }
    send();
  };

  const nameIn = (rows: { id: string; label: string }[], value: string) => rows.find((item) => item.id === value)?.label ?? '';
  const nextStep = () => {
    setLocalError('');
    if (mode === 'create' && page === 0 && tripCreateAssignment(vehicleId, driverId) === 'both') {
      setLocalError(t('ops.assignBoth'));
      return false;
    }
    if (page === 2 && freightProblem) {
      setLocalError(`${t('ops.freight')}: ${freightProblem}`);
      return false;
    }
    return true;
  };

  return (
    <AppScreen
      scroll
      header={header}
      footer={<StepFooter steps={steps} submitLabel={t('ops.save')} onSubmit={submit} onNext={nextStep} loading={save.isPending} message={message} />}
    >
      {subscription ? <SubscriptionBlockedState code={classified?.code} /> : null}
      {options.isError ? <ErrorState onRetry={() => { void options.refetch(); }} /> : null}
      <StepProgress step={steps.step} titles={titles} />
      {page === 0 ? (
        <AppCard style={{ gap: space.lg }}>
          <SelectInput required={Boolean(driverId)} searchable label={t('ops.vehicle')} value={vehicleId} onChange={setVehicleId} options={toOptions(options.data?.vehicles)} error={localError && !vehicleId && driverId ? t('ops.assignBoth') : fieldError('vehicle_id')} />
          <SelectInput required={Boolean(vehicleId)} searchable label={t('ops.driver')} value={driverId} onChange={setDriverId} options={toOptions(options.data?.drivers)} error={localError && !driverId && vehicleId ? t('ops.assignBoth') : fieldError('driver_id')} />
          {needsLink ? <AppButton label={t('ops.linkAndSave')} variant="secondary" loading={link.isPending} onPress={() => setConfirmingLink(true)} /> : null}
        </AppCard>
      ) : null}
      {page === 1 ? (
        <AppCard style={{ gap: space.lg }}>
          <LocationSelect label={t('ops.origin')} value={originId} onChange={setOriginId} fallback={places} canAdd={canAddPlace} error={fieldError('origin_location_id')} />
          <LocationSelect label={t('ops.destination')} value={destinationId} onChange={setDestinationId} fallback={places} canAdd={canAddPlace} error={fieldError('destination_location_id')} />
          <DateField label={t('ops.startDate')} value={startDate} onChange={setStartDate} error={fieldError('planned_start_date')} />
          <DateField label={t('ops.endDate')} value={endDate} onChange={setEndDate} error={fieldError('planned_end_date')} />
          {meter ? <AppInput label={t('ops.odometerStart')} value={odometerStart} onChangeText={setOdometerStart} keyboardType="decimal-pad" error={fieldError('odometer_start')} /> : null}
          {meter && status === 'completed' ? <AppInput label={t('ops.odometerEnd')} value={odometerEnd} onChangeText={setOdometerEnd} keyboardType="decimal-pad" error={fieldError('odometer_end')} /> : null}
        </AppCard>
      ) : null}
      {page === 2 ? (
        <>
          <AppCard style={{ gap: space.lg }}>
            <SelectInput searchable label={t('ops.party')} value={partyId} onChange={setPartyId} options={toOptions(options.data?.parties)} error={fieldError('party_id')} />
            {role !== 'driver' ? (
              <AppInput label={t('ops.freight')} value={freight} onChangeText={setFreight} keyboardType="decimal-pad" autoCapitalize="none" error={(localError ? freightProblem : undefined) ?? fieldError('freight_amount')} />
            ) : null}
          </AppCard>
          <MoreSection label={t('entry.moreDetails')} summary={[loading, unloading, notes].filter(Boolean).join(' · ')} forceOpen={Boolean(fieldError('loading_details') || fieldError('unloading_details') || fieldError('notes'))}>
            <AppInput label={t('ops.loading')} value={loading} onChangeText={setLoading} error={fieldError('loading_details')} />
            <AppInput label={t('ops.unloading')} value={unloading} onChangeText={setUnloading} error={fieldError('unloading_details')} />
            <AppInput label={t('ops.notes')} value={notes} onChangeText={setNotes} multiline error={fieldError('notes')} />
          </MoreSection>
        </>
      ) : null}
      {page === 3 ? (
        <>
          <AppCard>
            {/* The four things a trip needs show a dash when left out, so the check is never blank. */}
            <FactRows
              facts={[
                { label: t('ops.vehicle'), value: (mode === 'create' ? nameIn(toOptions(options.data?.vehicles), vehicleId) : initial('vehicle_registration_snapshot')) || '—' },
                { label: t('ops.driver'), value: (mode === 'create' ? nameIn(toOptions(options.data?.drivers), driverId) : initial('driver_name_snapshot')) || '—' },
                { label: t('ops.origin'), value: (nameIn(places, originId) || initial('origin_name_snapshot')) || '—' },
                { label: t('ops.destination'), value: (nameIn(places, destinationId) || initial('destination_name_snapshot')) || '—' },
                { label: t('ops.startDate'), value: startDate ? formatBusinessDate(startDate, locale) : '' },
                { label: t('ops.endDate'), value: endDate ? formatBusinessDate(endDate, locale) : '' },
                { label: t('ops.party'), value: nameIn(toOptions(options.data?.parties), partyId) },
                { label: t('ops.freight'), value: role !== 'driver' && freight.trim() ? formatInr(typedNumber(freight.trim())) : '' },
                { label: t('ops.notes'), value: notes },
              ]}
            />
          </AppCard>
          {mode === 'edit' && correctionReasonRequired(status) ? (
            <AppCard><AppInput required label={t('ops.correction')} value={reason} onChangeText={setReason} error={fieldError('correction_reason')} /></AppCard>
          ) : null}
        </>
      ) : null}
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
      <ConfirmationDialog
        visible={confirmingLink}
        title={t('ops.linkTitle')}
        body={t('ops.linkBody', { driver: nameIn(toOptions(options.data?.drivers), driverId), vehicle: nameIn(toOptions(options.data?.vehicles), vehicleId) })}
        confirmLabel={t('ops.linkConfirm')}
        cancelLabel={t('common.cancel')}
        onCancel={() => setConfirmingLink(false)}
        onConfirm={() => {
          setConfirmingLink(false);
          if (!link.isPending) link.mutate();
        }}
      />
      {guard.dialog}
    </AppScreen>
  );
}
