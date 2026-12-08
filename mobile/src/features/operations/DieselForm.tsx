import { useState } from 'react';
import { useWindowDimensions, View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { shouldEndSession } from '@/api/errors';
import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppInput } from '@/components/AppInput';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { DateField } from '@/components/DateField';
import { ErrorState } from '@/components/ErrorState';
import { RequiredCheck } from '@/components/FieldParts';
import { FilterBar } from '@/components/FilterBar';
import { InfoNote } from '@/components/InfoNote';
import { MoreSection } from '@/components/MoreSection';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SelectInput } from '@/components/SelectInput';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { showSuccess } from '@/components/Toast';
import { RecordPicker } from '@/features/accounting/RecordPicker';
import { AttachmentField } from '@/features/documents/AttachmentField';
import type { PickedDocument } from '@/features/documents/privateFile';
import { useUploadOnce } from '@/features/documents/useUploadOnce';
import { asRecord, collectionOf } from '@/features/masters/contract';
import { loadDropdowns } from '@/features/masters/masterApi';
import { OfflineEntryScreen } from '@/features/offline/OfflineEntryScreen';
import { canEnterDiesel, mutationRefusedOffline, stripDriverTree, textOf } from '@/features/operations/contract';
import { loadTrip, readClassified } from '@/features/operations/operationsApi';
import { useCurrentTrip } from '@/features/operations/useCurrentTrip';
import { useSendOnce } from '@/features/shared/useSendOnce';
import { useServerErrors } from '@/features/shared/useServerErrors';
import { problemText } from '@/features/shared/problem';
import { useUnsavedGuard } from '@/navigation/useUnsavedGuard';
import { tenantKey } from '@/session/identityBoundary';
import { useOperationRequest } from '@/session/useOperationRequest';
import { useTenantScope } from '@/session/useTenantScope';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { useSyncStore } from '@/sync/syncStore';
import { useTheme } from '@/theme/ThemeProvider';
import { layout, space } from '@/theme/tokens';
import { businessToday } from '@/utils/dates';
import { FactRows } from '@/components/FactRows';
import { formatBusinessDate, formatInr, litresForAmount, multiplyAmount } from '@/utils/money';
import { usePreferenceStore } from '@/stores/preferenceStore';

type Row = Record<string, unknown>;

/** Opened without a connection, a new entry goes to the encrypted queue. Decided once, so typing is never lost. */
export function DieselForm({ tripId, editId }: { tripId: string; editId?: number }) {
  const [offline] = useState(() => !useConnectivityStore.getState().online);
  const queueable = useSyncStore((state) => state.available === true && state.bootstrap !== null);
  if (editId) {
    return <EditDiesel id={editId} />;
  }
  return offline && queueable ? <OfflineEntryScreen action="diesel" initialTripId={tripId} /> : <DieselFields tripId={tripId} />;
}

function EditDiesel({ id }: { id: number }) {
  const { t } = useTranslation();
  const { userId, companyId, role, authenticated } = useTenantScope();
  const entry = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'diesel', 'edit', id),
    enabled: authenticated,
    gcTime: 0,
    retry: false,
    queryFn: async ({ signal }) => {
      const response = await api.request<Row>({ method: 'GET', path: `/diesel-entries/${id}`, signal });
      const record = asRecord(stripDriverTree(response.data.diesel_entry, role));
      if (!record) throw new Error('missing entry');
      return record;
    },
  });
  const header = { title: t('entry.editDiesel'), fallback: '/(app)/diesel' as const, icon: 'diesel' as const };
  if (entry.isError) return <AppScreen header={header}><ErrorState onRetry={() => { void entry.refetch(); }} /></AppScreen>;
  if (!entry.data) return <AppScreen header={header}><SkeletonLoader variant="detail" /></AppScreen>;
  return <DieselFields tripId="" entry={entry.data} />;
}

/** The same rate written two ways (94 and 94.00) is the same rate. */
const sameRate = (left: string, right: string) => multiplyAmount('1', left) !== null && multiplyAmount('1', left) === multiplyAmount('1', right);
const trimZeros = (value: string) => (value.includes('.') ? value.replace(/\.?0+$/, '') : value);

function DieselFields({ tripId, entry }: { tripId: string; entry?: Row }) {
  const { t } = useTranslation();
  const locale = usePreferenceStore((state) => state.locale);
  const window = useWindowDimensions();
  const router = useRouter();
  const { colors } = useTheme();
  const client = useQueryClient();
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const online = useConnectivityStore((state) => state.online);
  const editing = entry !== undefined;
  const posted = entry?.posted === true;
  // A posted purchase is corrected by reversal and a new posting; only the owner's accounting role may.
  const canCorrect = permissions.includes('accounting.reverse') || permissions.includes('accounting.manage');
  const readOnly = posted && !canCorrect;
  const verified = Boolean(entry && textOf(entry, 'verified_at'));
  const initial = (key: string) => (entry ? textOf(entry, key) : '');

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
      const response = await api.request<Row>({ method: 'GET', path: '/vehicles?per_page=100', signal });
      return collectionOf(response.data, 'vehicles').map((row) => ({ id: Number(row.id), label: textOf(row, 'registration_number') }));
    },
    enabled: authenticated && (options.isSuccess || role === 'driver'),
    retry: false,
  });
  // Opened from a trip, that trip's vehicle is the one being filled.
  const fromTrip = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'trips', 'entry-trip', tripId),
    enabled: authenticated && tripId !== '',
    queryFn: ({ signal }) => loadTrip(Number(tripId), role, signal),
    retry: false,
  });

  const [vehicleChoice, setVehicleChoice] = useState(initial('vehicle_id'));
  const [pumpChoice, setPumpChoice] = useState(initial('fuel_pump_id'));
  const [tripChoice, setTripChoice] = useState<string | null>(entry ? initial('trip_id') : null);
  const [litres, setLitres] = useState(trimZeros(initial('litres')));
  /** The bill shows either litres or the money paid; the other is worked out. */
  const [by, setBy] = useState<'litres' | 'amount'>(initial('entry_basis') === 'amount' ? 'amount' : 'litres');
  const storedBill = initial('entry_basis') === 'amount' ? trimZeros(initial('amount')) : '';
  const [billTotal, setBillTotal] = useState(storedBill);
  const [odometer, setOdometer] = useState(trimZeros(initial('odometer_reading')));
  const today = businessToday();
  const [filledOn, setFilledOn] = useState(initial('filled_on') || today);
  /** `null` follows the rate on file; text is the rate the user typed. */
  const [typedRate, setTypedRate] = useState<string | null>(null);
  const [payment, setPayment] = useState(initial('payment_mode') || 'cash');
  const [fullTank, setFullTank] = useState(entry?.is_full_tank === true ? '1' : '0');
  const [notes, setNotes] = useState(initial('notes'));
  const [correction, setCorrection] = useState('');
  const [file, setFile] = useState<PickedDocument | null>(null);
  const [notice, setNotice] = useState('');

  // A driver does not pick what there is only one of: the vehicle of the trip on the road, or the one assigned.
  const driverTrip = useCurrentTrip(role === 'driver' ? undefined : '');
  const assigned = vehicles.data ?? [];
  const driverVehicle = role !== 'driver' ? ''
    : driverTrip && assigned.some((item) => String(item.id) === driverTrip.vehicleId) ? driverTrip.vehicleId
      : assigned.length === 1 ? String(assigned[0].id) : '';
  const vehicleId = vehicleChoice || (fromTrip.data ? textOf(fromTrip.data, 'vehicle_id') : '') || driverVehicle;
  const current = useCurrentTrip(vehicleId);
  const tripValue = tripChoice ?? (tripId || (current && current.vehicleId === vehicleId ? current.id : ''));
  const pumps = options.data?.fuel_pumps ?? [];
  const pumpId = pumpChoice || (pumps.length === 1 ? String(pumps[0].id) : '');

  // A stored entry keeps its own rate until the pump is changed or another rate is typed (ADR-020).
  const keepsStoredRate = editing && pumpId === initial('fuel_pump_id');
  const rateOnFile = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'pump-rate', pumpId, filledOn),
    enabled: authenticated && online && pumpId !== '' && filledOn !== '',
    queryFn: async ({ signal }) => {
      const response = await api.request<Row>({ method: 'GET', path: `/fuel-pumps/${pumpId}/applicable-rate?date=${filledOn}`, signal });
      const last = asRecord(response.data.last_paid) ?? {};
      return { rate: textOf(asRecord(response.data.rate) ?? {}, 'rate_per_litre'), lastPaid: textOf(last, 'rate_per_litre'), lastPaidOn: textOf(last, 'filled_on') };
    },
    retry: false,
  });
  const pumpRate = rateOnFile.data?.rate ?? '';
  // With no rate on file, the rate last paid at this pump is offered. It is only a suggestion, never the pump's rate (UAT-013).
  const suggested = !keepsStoredRate && pumpRate === '' ? rateOnFile.data?.lastPaid ?? '' : '';
  const lastPaidNote = suggested ? { rate: formatInr(suggested), date: formatBusinessDate(rateOnFile.data?.lastPaidOn ?? '', locale) } : null;
  const followed = keepsStoredRate ? initial('rate_per_litre') : pumpRate || suggested;
  const rate = typedRate ?? trimZeros(followed);
  const noRate = pumpId !== '' && rateOnFile.isSuccess && pumpRate === '' && !keepsStoredRate;
  // The rate sent with the bill: what was typed, or the suggestion left as it is.
  const billRate = (typedRate ?? suggested).trim();
  const litresFromBill = by === 'amount' ? litresForAmount(billTotal, rate) : null;
  const litresValue = by === 'amount' ? litresFromBill ?? '' : litres;
  // Entered by amount, the money on the bill is the total; the litres are only worked out from it.
  const amount = by === 'amount' ? (litresFromBill ? multiplyAmount('1', billTotal) : null) : multiplyAmount(litresValue, rate);

  const [submitOperation, startNewOperation] = useOperationRequest();
  const [uploadOnce, forgetUpload] = useUploadOnce();
  const [reading, setReading] = useState(false);
  const dirty = editing
    ? litres !== trimZeros(initial('litres')) || odometer !== trimZeros(initial('odometer_reading')) || filledOn !== initial('filled_on')
      || billTotal !== storedBill || pumpId !== initial('fuel_pump_id') || typedRate !== null || notes !== initial('notes') || correction !== '' || file !== null
      || payment !== (initial('payment_mode') || 'cash') || (fullTank === '1') !== (entry?.is_full_tank === true) || tripValue !== initial('trip_id')
    : [vehicleChoice, pumpChoice, litres, billTotal, odometer, notes].some((value) => value !== '') || typedRate !== null || filledOn !== today || file !== null;
  const guard = useUnsavedGuard(dirty);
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
        odometer_reading: odometer.trim(),
        is_full_tank: fullTank === '1',
      };
      if (!readOnly) {
        Object.assign(body, { fuel_pump_id: pumpId, litres: litresValue.trim(), payment_mode: payment, filled_on: filledOn });
        if (by === 'amount') body.bill_amount = billTotal.trim();
        if (tripValue) body.trip_id = tripValue;
        const typed = billRate;
        if (typed !== '' && (pumpRate === '' || !sameRate(typed, pumpRate) || keepsStoredRate)) {
          // The rate on the bill is stored as it is; pump rates are managed apart, on the pump (UAT-014).
          body.rate_per_litre = typed;
        }
      }
      if (notes || editing) body.notes = notes;
      if (receipt) body.receipt_attachment_id = receipt;
      if (editing) {
        if (correction.trim()) body.correction_reason = correction.trim();
        return submitOperation({ method: 'PATCH', path: `/diesel-entries/${textOf(entry, 'id')}`, body });
      }
      body.vehicle_id = vehicleId;
      return submitOperation({ method: 'POST', path: role === 'driver' ? '/driver/diesel-entries' : '/diesel-entries', body });
    },
    onSuccess: async () => {
      startNewOperation();
      forgetUpload();
      // Every screen built from these entries is refreshed: lists, trip totals, pump and report figures.
      for (const name of ['diesel', 'diesel-entry', 'trips', 'trip-report', 'trip-settlement', 'advance-settlement', 'trip-entries', 'accounting-list', 'reports']) {
        await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, name) });
      }
      showSuccess(t('common.saved'));
      guard.leave(() => router.back());
    },
  });
  const fieldError = useServerErrors(save.error, {
    vehicle_id: vehicleId, fuel_pump_id: pumpId, litres: litresValue, odometer_reading: odometer, filled_on: filledOn,
    rate_per_litre: rate, notes, bill_amount: billTotal,
  });
  // Staff who may only add a note or photo to a posted entry are not offered a money correction.
  const header = { title: readOnly ? t('entry.editNotePhoto') : editing ? t('entry.editDiesel') : t('ops.addDiesel'), fallback: '/(app)/diesel' as const, icon: 'diesel' as const };
  if (!authenticated || !canEnterDiesel(permissions) || (editing && role === 'driver' && verified)) {
    return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  }
  const classified = readClassified(save.error);
  const labels: Record<string, string> = {
    vehicle_id: t('ops.vehicle'), filled_on: t('entry.date'), fuel_pump_id: t('ops.pump'), bill_amount: t('entry.billAmount'),
    litres: t('ops.dieselLitres'), odometer_reading: t('entry.meter'), notes: t('ops.notes'),
  };
  const problem = notice || (classified && !shouldEndSession(classified) ? problemText(classified, labels, fieldError) : '');
  const submit = () => {
    if (mutationRefusedOffline(online)) {
      setNotice(t('ops.offline'));
      return;
    }
    if (!vehicleId || !pumpId || !litresValue.trim() || !odometer.trim() || (noRate && !rate.trim()) || (editing && verified && !correction.trim())) {
      setNotice(t('validation.required'));
      return;
    }
    setNotice('');
    sendOnce((done) => save.mutate(undefined, { onSettled: done }));
  };
  const side = window.width >= 380 && window.fontScale <= 1.15;
  const toOptions = (rows: { id: number; label: string }[] | undefined) => (rows ?? []).map((item) => ({ id: String(item.id), label: item.label }));
  return (
    <RequiredCheck notice={notice}>
    <AppScreen
      scroll
      header={header}
      footer={
        <>
          {problem ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{problem}</AppText> : null}
          <View accessible accessibilityLiveRegion="polite" accessibilityLabel={`${t('entry.total')} ${amount ? formatInr(amount) : ''}`} style={{ flexDirection: 'row', flexWrap: 'wrap', alignItems: 'baseline', justifyContent: 'space-between', gap: space.sm }}>
            <AppText variant="label" muted>{t('entry.total')}</AppText>
            <AppText variant="display" tabular>{amount ? formatInr(amount) : '—'}</AppText>
          </View>
          <AppButton label={readOnly ? t('entry.saveChanges') : editing ? t('entry.saveChange') : t('ops.save')} trailing="›" loading={save.isPending || reading} onPress={submit} />
        </>
      }
    >
      {posted ? <InfoNote text={t(canCorrect ? 'entry.postedCorrectNote' : 'entry.postedNote')} /> : null}
      {readOnly ? (
        <AppCard>
          <FactRows
            facts={[
              { label: t('ops.vehicle'), value: toOptions(vehicles.data).find((item) => item.id === vehicleId)?.label ?? '' },
              { label: t('entry.trip'), value: initial('trip_number') },
              { label: t('ops.pump'), value: toOptions(pumps).find((item) => item.id === pumpId)?.label ?? '' },
              { label: t('ops.dieselLitres'), value: trimZeros(initial('litres')) },
              { label: t('entry.rate'), value: initial('rate_per_litre') ? formatInr(initial('rate_per_litre')) : '' },
              { label: t('entry.paidBy'), value: t(payment === 'credit' ? 'ops.credit' : 'ops.cash') },
              { label: t('entry.date'), value: formatBusinessDate(filledOn, locale) },
              { label: t('entry.meter'), value: trimZeros(initial('odometer_reading')) },
              { label: t('entry.total'), value: initial('amount') ? formatInr(initial('amount')) : '' },
            ]}
          />
        </AppCard>
      ) : null}
      {readOnly ? (verified ? (
        <AppCard style={{ gap: layout.stackGap }}>
          <AppInput required label={t('entry.whyChange')} value={correction} onChangeText={setCorrection} />
        </AppCard>
      ) : null) : (
        <AppCard style={{ gap: layout.stackGap }}>
          <SelectInput searchable required disabled={editing} label={t('ops.vehicle')} error={fieldError('vehicle_id')} value={vehicleId} onChange={(id) => { setVehicleChoice(id); setTripChoice(null); }} clearable={false} options={toOptions(vehicles.data)} emptyText={t('ops.noVehicle')} />
          {vehicles.isSuccess && vehicles.data.length === 0 ? <InfoNote text={t('ops.noVehicle')} /> : null}
          <RecordPicker source="trip" label={t('entry.trip')} value={tripValue} onChange={(id) => setTripChoice(id)} />
          <DateField label={t('entry.date')} error={fieldError('filled_on')} value={filledOn} onChange={(value) => { setFilledOn(value || today); setTypedRate(null); }} clearable={false} />
          <SelectInput searchable required label={t('ops.pump')} error={fieldError('fuel_pump_id')} value={pumpId} onChange={(id) => { setPumpChoice(id); setTypedRate(null); }} clearable={false} options={toOptions(pumps)} />
          <View style={{ gap: layout.labelGap }}>
            <AppText variant="label">{t('entry.billShows')}</AppText>
            <FilterBar value={by} onChange={(value) => { setBy(value === 'amount' ? 'amount' : 'litres'); if (value === 'litres' && litresFromBill) setLitres(trimZeros(litresFromBill)); }} options={[{ id: 'litres', label: t('entry.byLitres') }, { id: 'amount', label: t('entry.byAmount') }]} />
          </View>
          {/* Side by side where there is room; stacked on narrow phones and with large text. */}
          <View style={side ? { flexDirection: 'row', gap: space.sm, alignItems: 'flex-start' } : { gap: layout.stackGap }}>
            <View style={side ? { flex: 1 } : undefined}>
              {by === 'litres' ? (
                <AppInput required label={t('ops.dieselLitres')} error={fieldError('litres')} value={litres} onChangeText={setLitres} keyboardType="decimal-pad" />
              ) : (
                <AppInput
                  required
                  label={t('entry.billAmount')}
                  error={fieldError('bill_amount') ?? fieldError('litres')}
                  helper={litresFromBill ? `= ${trimZeros(litresFromBill)} ${t('entry.litresShort')}` : rate ? undefined : t('entry.rateFirst')}
                  value={billTotal}
                  onChangeText={setBillTotal}
                  keyboardType="decimal-pad"
                />
              )}
            </View>
            <View style={side ? { flex: 1 } : undefined}>
              <AppInput
                required={noRate}
                label={t('entry.billRate')}
                error={fieldError('rate_per_litre')}
                helper={lastPaidNote ? t(typedRate === null ? 'entry.lastPaid' : 'entry.lastPaidShort', lastPaidNote)
                  : noRate ? t('entry.firstBill') : pumpRate && typedRate === null && !keepsStoredRate ? t('entry.pumpRate') : undefined}
                value={rate}
                onChangeText={setTypedRate}
                keyboardType="decimal-pad"
              />
            </View>
          </View>
          <AppInput required label={t('entry.meter')} error={fieldError('odometer_reading')} value={odometer} onChangeText={setOdometer} keyboardType="decimal-pad" />
          {posted ? null : (
            <View style={{ gap: layout.labelGap }}>
              <AppText variant="label">{t('entry.paidBy')}</AppText>
              <FilterBar value={payment} onChange={setPayment} options={[{ id: 'cash', label: t('ops.cash') }, { id: 'credit', label: t('ops.credit') }]} />
            </View>
          )}
          {editing ? <AppInput required={verified} label={t('entry.whyChange')} value={correction} onChangeText={setCorrection} /> : null}
        </AppCard>
      )}
      <AppCard style={{ gap: layout.stackGap }}>
        <AttachmentField file={file} onChange={setFile} onBusyChange={setReading} />
      </AppCard>
      <MoreSection label={t('entry.moreDetails')} forceOpen={readOnly || Boolean(fieldError('notes'))} summary={[fullTank === '1' ? t('ops.full') : '', notes].filter(Boolean).join(' · ')}>
        <FilterBar value={fullTank} onChange={setFullTank} options={[{ id: '0', label: t('ops.notFull') }, { id: '1', label: t('ops.full') }]} />
        <AppInput label={t('ops.notes')} error={fieldError('notes')} value={notes} onChangeText={setNotes} />
      </MoreSection>
      {guard.dialog}
    </AppScreen>
    </RequiredCheck>
  );
}
