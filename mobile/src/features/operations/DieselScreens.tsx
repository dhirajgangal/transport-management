import { useFeatures } from '@/features/subscription/useFeatures';
import { RequiredCheck } from '@/components/FieldParts';
import { StatusBadge } from '@/components/StatusBadge';
import { ActionSheet, type SheetAction } from '@/features/shared/ActionSheet';
import { useState } from 'react';
import { FlatList, RefreshControl, View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { shouldEndSession } from '@/api/errors';
import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppInput } from '@/components/AppInput';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { DateField } from '@/components/DateField';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { FactRows } from '@/components/FactRows';
import { FilterBar } from '@/components/FilterBar';
import { FinancialSummaryCard } from '@/components/FinancialSummaryCard';
import { InfoNote } from '@/components/InfoNote';
import { GroupedRow, ListItem } from '@/components/ListItem';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SelectInput } from '@/components/SelectInput';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { showSuccess } from '@/components/Toast';
import { useUploadOnce } from '@/features/documents/useUploadOnce';
import { AttachmentField } from '@/features/documents/AttachmentField';
import { sharePrivateAttachment, type PickedDocument } from '@/features/documents/privateFile';
import { asRecord, collectionOf } from '@/features/masters/contract';
import { OfflineEntryScreen } from '@/features/offline/OfflineEntryScreen';
import { loadDropdowns } from '@/features/masters/masterApi';
import { readableDate } from '@/features/masters/presentation';
import { canEnterDiesel, mutationRefusedOffline, stripDriverTree, textOf } from '@/features/operations/contract';
import { loadDiesel, readClassified } from '@/features/operations/operationsApi';
import { useEntryNames } from '@/features/operations/useEntryNames';
import { useEntryRead } from '@/features/operations/useEntryRead';
import { valueLabel } from '@/features/shared/labels';
import { useSendOnce } from '@/features/shared/useSendOnce';
import { useUnsavedGuard } from '@/navigation/useUnsavedGuard';
import { tenantKey } from '@/session/identityBoundary';
import { useOperationRequest } from '@/session/useOperationRequest';
import { useTenantScope } from '@/session/useTenantScope';
import { useServerErrors } from '@/features/shared/useServerErrors';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { useSyncStore } from '@/sync/syncStore';
import { useTheme } from '@/theme/ThemeProvider';
import { useRefreshColors } from '@/theme/useRefreshColors';
import { layout, space } from '@/theme/tokens';
import { formatInr } from '@/utils/money';

export function DieselList() {
  const { t } = useTranslation();
  const refreshColors = useRefreshColors();
  const router = useRouter();
  const locale = usePreferenceStore((state) => state.locale);
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const features = useFeatures();
  const allowed = authenticated && (canEnterDiesel(permissions) || role === 'owner' || role === 'office_staff');
  const read = useEntryRead(allowed, userId, companyId, role, 'diesel');
  const list = useInfiniteQuery({
    ...read,
    initialPageParam: 1,
    queryFn: ({ pageParam, signal }) => loadDiesel(role, pageParam, signal),
    getNextPageParam: (last) => (last.page < last.lastPage ? last.page + 1 : undefined),
    retry: false,
  });
  const nameOf = useEntryNames(allowed);
  const data = read.enabled && !list.isError ? list.data : undefined;
  const total = data?.pages[0]?.total;
  const header = {
    title: t('ops.dieselTitle'),
    subtitle: typeof total === 'number' ? t('ops.entryCount', { count: total }) : undefined,
    fallback: '/(app)/home' as const,
    icon: 'diesel' as const,
  };
  if (!allowed) {
    return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  }
  const items = data?.pages.flatMap((page) => page.items) ?? [];
  const error = readClassified(list.error);
  const canEnter = canEnterDiesel(permissions);
  const openNew = () => router.push('/(app)/diesel/new');
  return (
    <AppScreen header={header} padded={false} footer={!canEnter ? undefined : features.allows('/diesel/new') ? <AppButton label={t('ops.addDiesel')} trailing="›" onPress={openNew} /> : <InfoNote text={t('subscription.featureOff')} />}>
      <FlatList
        data={items}
        keyExtractor={(item) => String(item.id)}
        refreshControl={<RefreshControl {...refreshColors} refreshing={list.isRefetching && !list.isFetchingNextPage} onRefresh={() => { void list.refetch(); }} />}
        contentContainerStyle={{ padding: layout.screenPadding }}
        ListHeaderComponent={
          <View style={{ gap: layout.stackGap }}>
            {error?.kind === 'forbidden' ? <PermissionDeniedState /> : null}
            {error && error.kind !== 'forbidden' ? <ErrorState onRetry={() => { void list.refetch(); }} /> : null}
            {list.isLoading ? <SkeletonLoader /> : null}
            {list.isSuccess && items.length === 0 ? (
              <EmptyState icon="diesel" title={t('ops.emptyTitle')} body={t('ops.emptyBody')} />
            ) : null}
          </View>
        }
        renderItem={({ item, index }) => (
          <GroupedRow index={index} count={items.length}>
            <ListItem
              icon="diesel"
              title={readableDate(textOf(item, 'filled_on'), locale) || t('ops.dieselTitle')}
              // The pump name has its own lines, so a long one wraps instead of being cut.
              subtitle={nameOf('fuel_pumps', item.fuel_pump_id) || undefined}
              detail={[`${textOf(item, 'litres')} ${t('ops.litreUnit')}`, nameOf('vehicles', item.vehicle_id), valueLabel(t, textOf(item, 'payment_mode'))].filter(Boolean).join(' · ')}
              right={<AppText weight="semibold" tabular>{formatInr(textOf(item, 'amount'))}</AppText>}
              onPress={() => router.push(`/(app)/diesel/${String(item.id)}`)}
            />
          </GroupedRow>
        )}
        ListFooterComponent={list.hasNextPage ? <View style={{ paddingTop: space.md }}><AppButton label={t('ops.loadMore')} variant="secondary" loading={list.isFetchingNextPage} onPress={() => { void list.fetchNextPage(); }} /></View> : undefined}
      />
    </AppScreen>
  );
}

/** Opened without a connection, the entry goes to the encrypted queue. Decided once, so typing is never lost. */
export function DieselForm({ tripId }: { tripId: string }) {
  const [offline] = useState(() => !useConnectivityStore.getState().online);
  const queueable = useSyncStore((state) => state.available === true && state.bootstrap !== null);
  return offline && queueable ? <OfflineEntryScreen action="diesel" initialTripId={tripId} /> : <OnlineDieselForm {...{ tripId }} />;
}

function OnlineDieselForm({ tripId }: { tripId: string }) {
  const { t } = useTranslation();
  const router = useRouter();
  const { colors } = useTheme();
  const client = useQueryClient();
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const online = useConnectivityStore((state) => state.online);
  const options = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'masters-dropdowns'),
    enabled: authenticated,
    queryFn: ({ signal }) => loadDropdowns(signal),
    retry: false,
  });
  const vehicles = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'diesel-vehicles', role),
    queryFn: async ({ signal }) => {
      if ((options.data?.vehicles ?? []).length > 0) {
        return options.data?.vehicles ?? [];
      }
      const response = await api.request<Record<string, unknown>>({ method: 'GET', path: '/vehicles?per_page=100', signal });
      return collectionOf(response.data, 'vehicles').map((row) => ({ id: Number(row.id), label: textOf(row, 'registration_number') }));
    },
    enabled: authenticated && (options.isSuccess || role === 'driver'),
    retry: false,
  });
  const [vehicleId, setVehicleId] = useState('');
  const [pumpId, setPumpId] = useState('');
  const [litres, setLitres] = useState('');
  const [odometer, setOdometer] = useState('');
  const [filledOn, setFilledOn] = useState('');
  const [rate, setRate] = useState('');
  const [rateReason, setRateReason] = useState('');
  const [payment, setPayment] = useState('cash');
  const [fullTank, setFullTank] = useState('0');
  const [notes, setNotes] = useState('');
  const [file, setFile] = useState<PickedDocument | null>(null);
  const [notice, setNotice] = useState('');
  // A driver with one assigned vehicle does not have to pick it. It is shown, and still counts as
  // untouched input for the unsaved-changes question.
  const onlyVehicle = role === 'driver' && vehicles.data?.length === 1 ? String(vehicles.data[0].id) : '';
  const chosenVehicle = vehicleId || onlyVehicle;
  const [submitOperation, startNewOperation] = useOperationRequest();
  const [uploadOnce, forgetUpload] = useUploadOnce();
  const [reading, setReading] = useState(false);
  const guard = useUnsavedGuard([vehicleId, pumpId, litres, odometer, filledOn, rate, rateReason, notes].some((value) => value !== '') || file !== null);
  const sendOnce = useSendOnce();
  const save = useMutation({
    mutationFn: async () => {
      let receipt: string | undefined;
      if (file) {
        const uploaded = await uploadOnce('/attachments', file, { purpose: 'diesel_receipt', attachable_type: 'diesel_entry' });
        const attachment = asRecord(uploaded.attachment);
        receipt = attachment ? String(attachment.id) : undefined;
      }
      const body: Record<string, string | boolean> = {
        vehicle_id: chosenVehicle,
        fuel_pump_id: pumpId,
        litres: litres.trim(),
        odometer_reading: odometer.trim(),
        payment_mode: payment,
        is_full_tank: fullTank === '1',
      };
      if (tripId) body.trip_id = tripId;
      if (filledOn) body.filled_on = filledOn;
      if (rate.trim() !== '') {
        body.rate_per_litre = rate.trim();
        body.rate_override_reason = rateReason.trim();
      }
      if (notes) body.notes = notes;
      if (receipt) body.receipt_attachment_id = receipt;
      return submitOperation({ method: 'POST', path: role === 'driver' ? '/driver/diesel-entries' : '/diesel-entries', body });
    },
    onSuccess: async () => {
      startNewOperation();
      forgetUpload();
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'diesel') });
      // The trip's totals are built from these entries, and its screen is still mounted underneath.
      for (const name of ['trip-report', 'trip-settlement', 'advance-settlement']) {
        await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, name) });
      }
      showSuccess(t('common.saved'));
      guard.leave(() => router.back());
    },
  });
  const fieldError = useServerErrors(save.error, {
    vehicle_id: chosenVehicle, fuel_pump_id: pumpId, litres, odometer_reading: odometer, filled_on: filledOn,
    rate_per_litre: rate, rate_override_reason: rateReason, notes,
  });
  const header = { title: t('ops.addDiesel'), fallback: '/(app)/diesel' as const, icon: 'diesel' as const };
  if (!authenticated || !canEnterDiesel(permissions)) {
    return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  }
  const classified = readClassified(save.error);
  const problem = notice || (classified && !shouldEndSession(classified) ? classified.message : '');
  const submit = () => {
    if (mutationRefusedOffline(online)) {
      setNotice(t('ops.offline'));
      return;
    }
    if (!chosenVehicle || !pumpId || !litres.trim() || !odometer.trim()) {
      setNotice(t('validation.required'));
      return;
    }
    setNotice('');
    sendOnce((done) => save.mutate(undefined, { onSettled: done }));
  };
  const toOptions = (rows: { id: number; label: string }[] | undefined) => (rows ?? []).map((item) => ({ id: String(item.id), label: item.label }));
  return (
    <RequiredCheck notice={notice}>
    <AppScreen
      scroll
      header={header}
      footer={
        <>
          {problem ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{problem}</AppText> : null}
          <AppButton label={t('ops.save')} trailing="›" loading={save.isPending || reading} onPress={submit} />
        </>
      }
    >
      <AppCard style={{ gap: layout.stackGap }}>
        <SelectInput searchable required label={t('ops.vehicle')} error={fieldError('vehicle_id')} value={chosenVehicle} onChange={setVehicleId} clearable={!onlyVehicle} options={toOptions(vehicles.data)} emptyText={t('ops.noVehicle')} />
        {vehicles.isSuccess && vehicles.data.length === 0 ? <InfoNote text={t('ops.noVehicle')} /> : null}
        <SelectInput searchable required label={t('ops.pump')} error={fieldError('fuel_pump_id')} value={pumpId} onChange={setPumpId} options={toOptions(options.data?.fuel_pumps)} />
        <AppInput required label={t('ops.dieselLitres')} error={fieldError('litres')} value={litres} onChangeText={setLitres} keyboardType="decimal-pad" />
        <AppInput required label={t('ops.odometer')} error={fieldError('odometer_reading')} value={odometer} onChangeText={setOdometer} keyboardType="decimal-pad" />
        <DateField label={t('ops.entryDate')} error={fieldError('filled_on')} value={filledOn} onChange={setFilledOn} />
        <FilterBar value={payment} onChange={setPayment} options={[{ id: 'cash', label: t('ops.cash') }, { id: 'credit', label: t('ops.credit') }]} />
        <FilterBar value={fullTank} onChange={setFullTank} options={[{ id: '0', label: t('ops.notFull') }, { id: '1', label: t('ops.full') }]} />
      </AppCard>
      <InfoNote text={t('ops.rateOptional')} />
      <AppCard style={{ gap: layout.stackGap }}>
        <AppInput label={t('ops.dieselRate')} error={fieldError('rate_per_litre')} value={rate} onChangeText={setRate} keyboardType="decimal-pad" />
        <AppInput label={t('ops.reason')} error={fieldError('rate_override_reason')} value={rateReason} onChangeText={setRateReason} />
        <AppInput label={t('ops.notes')} error={fieldError('notes')} value={notes} onChangeText={setNotes} />
        <AttachmentField file={file} onChange={setFile} onBusyChange={setReading} />
      </AppCard>
      {guard.dialog}
    </AppScreen>
    </RequiredCheck>
  );
}

export function DieselDetail({ id }: { id: number }) {
  const { t } = useTranslation();
  const router = useRouter();
  const locale = usePreferenceStore((state) => state.locale);
  const [photoFailed, setPhotoFailed] = useState(false);
  const { colors } = useTheme();
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const allowed = authenticated && (canEnterDiesel(permissions) || role === 'owner' || role === 'office_staff');
  const read = useEntryRead(allowed, userId, companyId, role, 'diesel-entry', id);
  const entry = useQuery({
    ...read,
    queryFn: async ({ signal }) => {
      const response = await api.request<Record<string, unknown>>({ method: 'GET', path: `/diesel-entries/${id}`, signal });
      return asRecord(stripDriverTree(response.data.diesel_entry, role));
    },
    retry: false,
  });
  const nameOf = useEntryNames(allowed);
  const [action, setAction] = useState<SheetAction | null>(null);
  const header = { title: t('ops.dieselTitle'), fallback: '/(app)/diesel' as const, icon: 'diesel' as const };
  const denied = <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  if (!allowed) {
    return denied;
  }
  if (!read.enabled || entry.isLoading) return <AppScreen header={header}><SkeletonLoader variant="detail" /></AppScreen>;
  const error = readClassified(entry.error);
  if (entry.isError || !entry.data) {
    if (error?.kind === 'forbidden' || error?.kind === 'not_found' || error?.kind === 'unauthenticated') {
      return denied;
    }
    return <AppScreen header={header}><ErrorState onRetry={() => { void entry.refetch(); }} /></AppScreen>;
  }
  const row = entry.data;
  const receipt = textOf(row, 'receipt_attachment_id');
  return (
    <AppScreen scroll header={header}>
      <FinancialSummaryCard
        artwork={false}
        label={t('ops.amount')}
        value={formatInr(textOf(row, 'amount'))}
        note={`${textOf(row, 'litres')} ${t('ops.litreUnit')} · ${readableDate(textOf(row, 'filled_on'), locale)}`}
      />
      <AppCard>
        <FactRows
          facts={[
            { label: t('ops.vehicle'), value: nameOf('vehicles', row.vehicle_id) },
            { label: t('ops.pump'), value: nameOf('fuel_pumps', row.fuel_pump_id) },
            { label: t('ops.dieselRate'), value: formatInr(textOf(row, 'rate_per_litre')) },
            { label: t('ops.odometer'), value: textOf(row, 'odometer_reading') },
            { label: t('ops.paymentMode'), value: valueLabel(t, textOf(row, 'payment_mode')) },
            { label: t('ops.tank'), value: textOf(row, 'is_full_tank') === 'true' ? t('ops.full') : t('ops.notFull') },
            { label: t('ops.notes'), value: textOf(row, 'notes') },
          ]}
        />
      </AppCard>
      {receipt ? <AppButton label={t('ops.photo')} icon="document" variant="secondary" onPress={() => { setPhotoFailed(false); void sharePrivateAttachment(Number(receipt)).catch(() => setPhotoFailed(true)); }} /> : null}
      {photoFailed ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{t('error.body')}</AppText> : null}
      {textOf(row, 'verified_at') ? <StatusBadge label={t('ops.verified')} tone="success" /> : null}
      {!textOf(row, 'verified_at') && permissions.includes('diesel.manage') ? (
        <AppButton label={t('odometer.verifyDiesel')} onPress={() => setAction({ title: t('odometer.verifyDiesel'), path: `/diesel-entries/${id}/verify`, note: formatInr(textOf(row, 'amount')) })} />
      ) : null}
      <ActionSheet action={action} onClose={() => setAction(null)} onDone={() => entry.refetch()} />
    </AppScreen>
  );
}
