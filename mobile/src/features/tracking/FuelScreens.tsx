import { tripRoute } from '@/features/operations/tripPresentation';
import { RequiredCheck } from '@/components/FieldParts';
import { useState } from 'react';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppInput } from '@/components/AppInput';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { FactRows } from '@/components/FactRows';
import { FilterBar } from '@/components/FilterBar';
import { InfoNote } from '@/components/InfoNote';
import { ListGroup, ListItem } from '@/components/ListItem';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SectionHeader } from '@/components/SectionHeader';
import { SelectInput } from '@/components/SelectInput';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { showSuccess } from '@/components/Toast';
import { AttachmentField } from '@/features/documents/AttachmentField';
import { sharePrivateAttachment, type PickedDocument } from '@/features/documents/privateFile';
import { useUploadOnce } from '@/features/documents/useUploadOnce';
import { asRecord, collectionOf } from '@/features/masters/contract';
import { loadDropdowns } from '@/features/masters/masterApi';
import { ChoiceChips } from '@/features/operations/ChoiceChips';
import { mutationRefusedOffline, textOf } from '@/features/operations/contract';
import { readClassified } from '@/features/operations/operationsApi';
import { tenantKey } from '@/session/identityBoundary';
import { useOperationRequest } from '@/session/useOperationRequest';
import { useTenantScope } from '@/session/useTenantScope';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { useTheme } from '@/theme/ThemeProvider';
import { space } from '@/theme/tokens';

type Row = Record<string, unknown>;

const METHODS = ['tank_balance', 'full_tank_to_full_tank', 'purchased_fuel_estimate'] as const;
const methodLabel = { tank_balance: 'ops.tank', full_tank_to_full_tank: 'ops.fullTank', purchased_fuel_estimate: 'ops.purchased' } as const;
const statusLabel = { complete: 'fuel.statusComplete', incomplete: 'fuel.statusIncomplete', invalid: 'fuel.statusInvalid', unavailable: 'fuel.statusUnavailable', estimated: 'ops.estimated' } as const;
const MOVEMENTS = ['transfer_in', 'transfer_out', 'drain', 'other'] as const;
const movementLabel = { transfer_in: 'fuel.transferIn', transfer_out: 'fuel.transferOut', drain: 'fuel.drain', other: 'fuel.other' } as const;
const litresPattern = /^\d{1,7}(\.\d{1,3})?$/;

const canManage = (permissions: string[]) => permissions.includes('trips.manage') || permissions.includes('diesel.manage');
const knownMethod = (value: string): (typeof METHODS)[number] | null => METHODS.find((m) => m === value) ?? null;

function useRead(key: string[], path: string, enabled = true) {
  const { userId, companyId, authenticated } = useTenantScope();
  return useQuery({
    queryKey: tenantKey({ userId, companyId }, 'fuel', ...key),
    enabled: authenticated && enabled,
    queryFn: async ({ signal }) => (await api.request<Row>({ method: 'GET', path, signal })).data,
    retry: false,
  });
}

function useVehicles(enabled: boolean) {
  const { userId, companyId } = useTenantScope();
  const options = useQuery({ queryKey: tenantKey({ userId, companyId }, 'masters-dropdowns'), enabled, queryFn: ({ signal }) => loadDropdowns(signal), retry: false });
  return ((options.data as Record<string, Row[]> | undefined)?.vehicles ?? []).map((row) => ({ id: String(row.id), label: String(row.label ?? row.id) }));
}

function Problem({ text }: { text: string }) {
  const { colors } = useTheme();
  return text ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{text}</AppText> : null;
}

/** Tank levels and photos for one trip, then the mileage the server works out from them. */
export function TankReadingsScreen({ tripId }: { tripId: string }) {
  const { t } = useTranslation();
  const router = useRouter();
  const { role, permissions } = useTenantScope();
  const allowed = canManage(permissions) || role === 'driver';
  const saved = useRead(['reading', tripId], `/trips/${tripId}/fuel-readings`, allowed);
  const header = { title: t('fuel.readingsTitle'), subtitle: t('sync.tripNumber', { id: tripId }), icon: 'diesel' as const, fallback: `/(app)/trips/${tripId}` as const };
  if (!allowed) return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  return (
    <AppScreen art="diesel" scroll header={header}>
      {saved.isError ? <ErrorState onRetry={() => { void saved.refetch(); }} /> : saved.data === undefined ? <SkeletonLoader variant="detail" rows={2} />
        // Keyed so the form starts from what the server holds.
        : <ReadingForm key={String(saved.dataUpdatedAt)} tripId={tripId} saved={asRecord(saved.data.trip_fuel_reading) ?? {}} />}
    </AppScreen>
  );
}

function ReadingForm({ tripId, saved }: { tripId: string; saved: Row }) {
  const { t } = useTranslation();
  const client = useQueryClient();
  const { userId, companyId, permissions } = useTenantScope();
  const online = useConnectivityStore((state) => state.online);
  const [opening, setOpening] = useState(textOf(saved, 'opening_tank_litres'));
  const [closing, setClosing] = useState(textOf(saved, 'closing_tank_litres'));
  const [method, setMethod] = useState(textOf(saved, 'requested_method'));
  const [openingPhoto, setOpeningPhoto] = useState<PickedDocument | null>(null);
  const [closingPhoto, setClosingPhoto] = useState<PickedDocument | null>(null);
  // Saving waits until a chosen photo has been read.
  const [readingOpening, setReadingOpening] = useState(false);
  const [readingClosing, setReadingClosing] = useState(false);
  const [openingFill, setOpeningFill] = useState(textOf(saved, 'opening_full_tank_diesel_entry_id'));
  const [closingFill, setClosingFill] = useState(textOf(saved, 'closing_full_tank_diesel_entry_id'));
  const [notice, setNotice] = useState('');
  const [submit, startNew] = useOperationRequest();
  const [uploadOpening, forgetOpening] = useUploadOnce();
  const [uploadClosing, forgetClosing] = useUploadOnce();
  const manage = canManage(permissions);
  const fills = useRead(['fills', tripId], `/diesel-entries?trip_id=${tripId}&per_page=50`, method === 'full_tank_to_full_tank');
  const fillOptions = collectionOf(fills.data ?? {}, 'diesel_entries')
    .filter((row) => row.is_full_tank === true)
    .map((row) => ({ id: textOf(row, 'id'), label: `${textOf(row, 'filled_at').slice(0, 10)} • ${textOf(row, 'litres')} L • ${textOf(row, 'odometer_reading')} km` }));

  const save = useMutation({
    mutationFn: async () => {
      const upload = async (file: PickedDocument, send: typeof uploadOpening) =>
        Number(asRecord((await send('/attachments', file, { purpose: 'fuel_tank_photo' })).attachment)?.id);
      // An emptied box means unknown, never zero.
      const body: Row = { opening_tank_litres: opening.trim() || null, closing_tank_litres: closing.trim() || null };
      if (method) body.requested_method = method;
      if (openingFill) body.opening_full_tank_diesel_entry_id = Number(openingFill);
      if (closingFill) body.closing_full_tank_diesel_entry_id = Number(closingFill);
      if (openingPhoto) body.opening_photo_attachment_id = await upload(openingPhoto, uploadOpening);
      if (closingPhoto) body.closing_photo_attachment_id = await upload(closingPhoto, uploadClosing);
      return submit({ method: 'POST', path: `/trips/${tripId}/fuel-readings`, body });
    },
    onSuccess: async () => {
      startNew();
      forgetOpening();
      forgetClosing();
      showSuccess(t('common.saved'));
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'fuel') });
    },
  });
  const press = () => {
    setNotice('');
    if (mutationRefusedOffline(online)) return setNotice(t('ops.offline'));
    if ([opening, closing].some((value) => value.trim() !== '' && !litresPattern.test(value.trim()))) return setNotice(t('fuel.badLitres'));
    save.mutate();
  };
  const savedPhoto = (side: 'opening' | 'closing') => {
    const id = Number(saved[`${side}_photo_attachment_id`] ?? 0);
    return id ? <AppButton label={t('fuel.viewPhoto')} variant="ghost" onPress={() => { void sharePrivateAttachment(id).catch(() => setNotice(t('error.title'))); }} /> : null;
  };

  return (
    <>
      <SectionHeader title={t('fuel.opening')} />
      <AppCard style={{ gap: space.md }}>
        <AppInput label={t('fuel.openingLitres')} value={opening} onChangeText={setOpening} keyboardType="decimal-pad" />
        {savedPhoto('opening')}
        <AttachmentField file={openingPhoto} onChange={setOpeningPhoto} onBusyChange={setReadingOpening} />
      </AppCard>
      <SectionHeader title={t('fuel.closing')} />
      <AppCard style={{ gap: space.md }}>
        <AppInput label={t('fuel.closingLitres')} value={closing} onChangeText={setClosing} keyboardType="decimal-pad" />
        {savedPhoto('closing')}
        <AttachmentField file={closingPhoto} onChange={setClosingPhoto} onBusyChange={setReadingClosing} />
      </AppCard>
      <InfoNote text={t('fuel.unknownNote')} />
      <SectionHeader title={t('fuel.method')} />
      <ChoiceChips group={t('fuel.method')} value={method} onChange={setMethod} options={METHODS.map((id) => ({ id, label: t(methodLabel[id]) }))} />
      {method === 'full_tank_to_full_tank' ? (
        <AppCard style={{ gap: space.md }}>
          <SelectInput label={t('fuel.openingFill')} value={openingFill} onChange={setOpeningFill} options={fillOptions} emptyText={t('fuel.noFullFill')} />
          <SelectInput label={t('fuel.closingFill')} value={closingFill} onChange={setClosingFill} options={fillOptions} emptyText={t('fuel.noFullFill')} />
        </AppCard>
      ) : null}
      <Problem text={notice || readClassified(save.error)?.message || ''} />
      <AppButton label={t('fuel.saveReadings')} loading={save.isPending || readingOpening || readingClosing} onPress={press} />
      {manage ? <MileageResult tripId={tripId} method={method} /> : null}
    </>
  );
}

function MileageResult({ tripId, method }: { tripId: string; method: string }) {
  const { t } = useTranslation();
  const client = useQueryClient();
  const { userId, companyId } = useTenantScope();
  const online = useConnectivityStore((state) => state.online);
  const suffix = method ? `?method=${method}` : '';
  const preview = useRead(['preview', tripId, method], `/trips/${tripId}/fuel-mileage/preview${suffix}`);
  const [submit, startNew] = useOperationRequest();
  const [done, setDone] = useState(false);
  const calculate = useMutation({
    mutationFn: () => submit({ method: 'POST', path: `/trips/${tripId}/fuel-mileage/calculate`, body: method ? { method } : {} }),
    onSuccess: async () => {
      startNew();
      setDone(true);
      showSuccess(t('common.saved'));
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'mileage') });
    },
  });
  const result = asRecord(preview.data?.mileage_preview);
  const status = textOf(result ?? {}, 'calculation_status') as keyof typeof statusLabel;
  const used = knownMethod(textOf(result ?? {}, 'measurement_method'));
  const value = (key: string, unit: string) => (textOf(result ?? {}, key) ? `${textOf(result ?? {}, key)} ${unit}` : '—');
  return (
    <>
      <SectionHeader title={t('fuel.result')} subtitle={t('fuel.resultNote')} />
      {preview.isError ? <ErrorState onRetry={() => { void preview.refetch(); }} /> : !result ? <SkeletonLoader rows={2} /> : (
        <AppCard style={{ gap: space.sm }}>
          <FactRows facts={[
            { label: t('track.status'), value: statusLabel[status] ? t(statusLabel[status]) : status },
            { label: t('fuel.method'), value: used ? t(methodLabel[used]) : '—' },
            { label: t('fuel.odometerDistance'), value: value('distance_km', 'km') },
            { label: t('fuel.consumed'), value: value('fuel_consumed_litres', 'L') },
            { label: t('track.kmpl'), value: value('km_per_litre', 'km/L') },
          ]} />
          {textOf(result, 'message') ? <AppText variant="caption" muted>{textOf(result, 'message')}</AppText> : null}
          <Problem text={readClassified(calculate.error)?.message ?? ''} />
          {done ? <AppText variant="caption" muted>{t('fuel.recorded')}</AppText> : null}
          <AppButton label={t('fuel.record')} variant="secondary" loading={calculate.isPending} disabled={!online} onPress={() => calculate.mutate()} />
        </AppCard>
      )}
    </>
  );
}

/** Fuel moved into or out of a tank outside a purchase. Records litres only; nothing is posted. */
export function FuelMovementsScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const client = useQueryClient();
  const { userId, companyId, permissions } = useTenantScope();
  const online = useConnectivityStore((state) => state.online);
  const allowed = canManage(permissions);
  const vehicles = useVehicles(allowed);
  const [vehicle, setVehicle] = useState('');
  const [trip, setTrip] = useState('');
  const [type, setType] = useState<string>('transfer_in');
  const [litres, setLitres] = useState('');
  const [notes, setNotes] = useState('');
  const [notice, setNotice] = useState('');
  const [submit, startNew] = useOperationRequest();
  const [byVehicle, setByVehicle] = useState('');
  const [byType, setByType] = useState('all');
  const query = `per_page=100${byVehicle ? `&vehicle_id=${byVehicle}` : ''}${byType === 'all' ? '' : `&movement_type=${byType}`}`;
  const list = useRead(['movements', query], `/fuel-tank-movements?${query}`, allowed);
  const trips = useRead(['movement-trips', vehicle], `/trips?vehicle_id=${vehicle}&per_page=30`, allowed && vehicle !== '');
  const save = useMutation({
    mutationFn: () => submit({
      method: 'POST',
      path: '/fuel-tank-movements',
      body: { vehicle_id: Number(vehicle), movement_type: type, litres: litres.trim(), ...(trip ? { trip_id: Number(trip) } : {}), ...(notes.trim() ? { notes: notes.trim() } : {}) },
    }),
    onSuccess: async () => {
      startNew();
      setLitres('');
      setNotes('');
      showSuccess(t('common.saved'));
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'fuel') });
    },
  });
  const header = { title: t('fuel.movementsTitle'), subtitle: t('fuel.movementsSubtitle'), icon: 'diesel' as const, fallback: '/(app)/tracking/mileage' as const };
  if (!allowed) return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  const press = () => {
    setNotice('');
    if (mutationRefusedOffline(online)) return setNotice(t('ops.offline'));
    if (!vehicle || !litres.trim()) return setNotice(t('validation.required'));
    if (!litresPattern.test(litres.trim()) || Number(litres) <= 0) return setNotice(t('fuel.badLitres'));
    save.mutate();
  };
  const rows = collectionOf(list.data ?? {}, 'fuel_tank_movements');
  const name = (id: unknown) => vehicles.find((row) => row.id === String(id))?.label ?? String(id);
  return (
    <RequiredCheck notice={notice}>
    <AppScreen scroll header={header}>
      <AppCard style={{ gap: space.md }}>
        <ChoiceChips value={type} onChange={setType} options={MOVEMENTS.map((id) => ({ id, label: t(movementLabel[id]) }))} />
        <SelectInput searchable required label={t('ops.vehicle')} value={vehicle} onChange={(id) => { setVehicle(id); setTrip(''); }} options={vehicles} />
        <SelectInput label={t('fuel.tripOptional')} value={trip} onChange={setTrip} options={collectionOf(trips.data ?? {}, 'trips').map((row) => ({ id: textOf(row, 'id'), label: [tripRoute(row), textOf(row, 'trip_number') || textOf(row, 'id')].filter(Boolean).join(' · ') }))} />
        <AppInput required label={t('fuel.litres')} value={litres} onChangeText={setLitres} keyboardType="decimal-pad" />
        <AppInput label={t('fuel.notes')} value={notes} onChangeText={setNotes} maxLength={500} />
        <Problem text={notice || readClassified(save.error)?.message || ''} />
        <AppButton label={t('fuel.saveMovement')} loading={save.isPending} onPress={press} />
      </AppCard>
      <SectionHeader title={t('fuel.history')} />
      <FilterBar value={byType} onChange={setByType} options={[{ id: 'all', label: t('fuel.allTypes') }, ...MOVEMENTS.map((id) => ({ id, label: t(movementLabel[id]) }))]} />
      <SelectInput label={t('fuel.filterVehicle')} value={byVehicle} onChange={setByVehicle} options={[{ id: '', label: t('fuel.allVehicles') }, ...vehicles]} />
      {list.isError ? <ErrorState onRetry={() => { void list.refetch(); }} /> : list.data === undefined ? <SkeletonLoader rows={3} /> : rows.length === 0 ? <EmptyState plain icon="diesel" title={t('ops.emptyTitle')} body={t('fuel.noMovements')} /> : (
        <ListGroup>
          {rows.map((row) => {
            const kind = MOVEMENTS.find((id) => id === textOf(row, 'movement_type')) ?? 'other';
            return <ListItem key={textOf(row, 'id')} icon="diesel" title={`${t(movementLabel[kind])} • ${textOf(row, 'litres')} L`} subtitle={[name(row.vehicle_id), textOf(row, 'occurred_at').slice(0, 10), textOf(row, 'notes')].filter(Boolean).join(' • ')} />;
          })}
        </ListGroup>
      )}
    </AppScreen>
    </RequiredCheck>
  );
}

/** Per-vehicle mileage method and warning level. Nothing is assumed when left empty. */
export function VehicleMileageSettingsScreen({ vehicleId }: { vehicleId: string }) {
  const { t } = useTranslation();
  const router = useRouter();
  const { permissions } = useTenantScope();
  const allowed = canManage(permissions);
  const saved = useRead(['settings', vehicleId], `/vehicles/${vehicleId}/mileage-settings`, allowed);
  const header = { title: t('fuel.settingsTitle'), subtitle: t('fuel.settingsSubtitle'), icon: 'analytics' as const, fallback: `/(app)/tracking/mileage/vehicle-${vehicleId}` as const };
  if (!allowed) return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  return (
    <AppScreen scroll header={header}>
      {saved.isError ? <ErrorState onRetry={() => { void saved.refetch(); }} /> : saved.data === undefined ? <SkeletonLoader variant="detail" rows={2} />
        : <SettingsForm key={String(saved.dataUpdatedAt)} vehicleId={vehicleId} saved={asRecord(saved.data.vehicle_mileage_setting) ?? {}} />}
    </AppScreen>
  );
}

function SettingsForm({ vehicleId, saved }: { vehicleId: string; saved: Row }) {
  const { t } = useTranslation();
  const client = useQueryClient();
  const { userId, companyId } = useTenantScope();
  const online = useConnectivityStore((state) => state.online);
  const [method, setMethod] = useState(textOf(saved, 'preferred_method'));
  const [expected, setExpected] = useState(textOf(saved, 'expected_km_per_litre'));
  const [threshold, setThreshold] = useState(textOf(saved, 'low_mileage_threshold_km_per_litre'));
  const [capacity, setCapacity] = useState(textOf(saved, 'tank_capacity_litres'));
  const [warnings, setWarnings] = useState(saved.warnings_enabled === true ? 'on' : 'off');
  const [notice, setNotice] = useState('');
  const [submit, startNew] = useOperationRequest();
  const save = useMutation({
    mutationFn: () => submit({
      method: 'PUT',
      path: `/vehicles/${vehicleId}/mileage-settings`,
      body: {
        preferred_method: method || null,
        expected_km_per_litre: expected.trim() || null,
        low_mileage_threshold_km_per_litre: threshold.trim() || null,
        tank_capacity_litres: capacity.trim() || null,
        warnings_enabled: warnings === 'on',
      },
    }),
    onSuccess: async () => {
      startNew();
      showSuccess(t('common.saved'));
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'fuel') });
    },
  });
  const press = () => {
    setNotice('');
    if (mutationRefusedOffline(online)) return setNotice(t('ops.offline'));
    if ([expected, threshold, capacity].some((value) => value.trim() !== '' && (!litresPattern.test(value.trim()) || Number(value) <= 0))) return setNotice(t('fuel.badNumber'));
    save.mutate();
  };
  return (
    <>
      <SectionHeader title={t('fuel.method')} />
      <ChoiceChips group={t('fuel.method')} value={method} onChange={setMethod} options={[{ id: '', label: t('fuel.noMethod') }, ...METHODS.map((id) => ({ id: id as string, label: t(methodLabel[id]) }))]} />
      <AppCard style={{ gap: space.md }}>
        <AppInput label={t('fuel.expected')} value={expected} onChangeText={setExpected} keyboardType="decimal-pad" />
        <AppInput label={t('fuel.threshold')} value={threshold} onChangeText={setThreshold} keyboardType="decimal-pad" />
        <AppInput label={t('fuel.capacity')} value={capacity} onChangeText={setCapacity} keyboardType="decimal-pad" />
        <AppText variant="label">{t('track.warnings')}</AppText>
        <ChoiceChips group={t('track.warnings')} value={warnings} onChange={setWarnings} options={[{ id: 'on', label: t('fuel.on') }, { id: 'off', label: t('fuel.off') }]} />
      </AppCard>
      <InfoNote text={t('fuel.settingsNote')} />
      <Problem text={notice || readClassified(save.error)?.message || ''} />
      <AppButton label={t('fuel.saveSettings')} loading={save.isPending} onPress={press} />
    </>
  );
}
