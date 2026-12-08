import { RequiredCheck } from '@/components/FieldParts';
import { useRef, useState } from 'react';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import * as Crypto from 'expo-crypto';
import { File } from 'expo-file-system';

import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppInput, type AppInputHandle } from '@/components/AppInput';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { DateField } from '@/components/DateField';
import { FilterBar } from '@/components/FilterBar';
import { FormError } from '@/components/FormError';
import { InfoNote } from '@/components/InfoNote';
import { MoreSection } from '@/components/MoreSection';
import { CategoryShortcuts } from '@/features/operations/CategoryShortcuts';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SelectInput } from '@/components/SelectInput';
import { showQueued } from '@/components/Toast';
import { appDatabaseExecutor } from '@/database/client';
import { AttachmentField } from '@/features/documents/AttachmentField';
import type { PickedDocument } from '@/features/documents/privateFile';
import { buildEntry, tripsAfterQueue, type EntryValues } from '@/features/offline/buildEntry';
import { offlineActions, type OfflineAction } from '@/features/offline/offlineActions';
import { refusalField, refusalKey, valuesFromEntry } from '@/features/offline/entryPresentation';
import { reconcileTracking } from '@/gps/tracking';
import { useSendOnce } from '@/features/shared/useSendOnce';
import { valueLabel } from '@/features/shared/labels';
import { useUnsavedGuard } from '@/navigation/useUnsavedGuard';
import { useTenantScope } from '@/session/useTenantScope';
import { correctEntry, queueEntry, type OfflineReceipt, type QueueRow } from '@/sync/outbox';
import { currentScope, useSyncStore } from '@/sync/syncStore';
import { useTheme } from '@/theme/ThemeProvider';
import { layout } from '@/theme/tokens';

/** The device's own calendar date. */
function localDate(now: Date): string {
  const pad = (value: number) => String(value).padStart(2, '0');
  return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
}

/** Reads the chosen file into the encrypted queue and removes the app's temporary copy. */
async function receiptOf(file: PickedDocument, purpose: string): Promise<OfflineReceipt> {
  const bytes = file.bytes ?? (await new File(file.uri).bytes());
  const digest = await Crypto.digest(Crypto.CryptoDigestAlgorithm.SHA256, bytes);
  const checksum = Array.from(new Uint8Array(digest), (byte) => byte.toString(16).padStart(2, '0')).join('');
  return { uuid: Crypto.randomUUID(), bytes, checksum, name: file.name, mimeType: file.mimeType, purpose };
}

function removeTemporary(file: PickedDocument): void {
  try {
    new File(file.uri).delete();
  } catch {
    // A file the app does not own stays where it is.
  }
}

/**
 * Saves an entry on the phone. With `correction`, it opens a refused entry with its values and receipt,
 * and sends it again under the same record id so the server can never apply it twice.
 */
export function OfflineEntryScreen({ action, initialTripId = '', correction }: { action: OfflineAction; initialTripId?: string; correction?: QueueRow }) {
  const { t } = useTranslation();
  const router = useRouter();
  const { colors } = useTheme();
  const { permissions, authenticated } = useTenantScope();
  const { available, bootstrap, queue, load, sync } = useSyncStore();
  const sendOnce = useSendOnce();
  // The single running trip and its vehicle are filled in; the person can still change them.
  const [start] = useState(() => {
    const saved = useSyncStore.getState().bootstrap;
    const running = (saved?.trips ?? []).filter((trip) => trip.status === 'in_progress');
    const wantsTrip = action === 'diesel' || action === 'expense' || action === 'load' || action === 'trip';
    const trip = saved?.trips.find((item) => String(item.id) === initialTripId) ?? (running.length === 1 && wantsTrip ? running[0] : undefined);
    const vehicles = saved?.masters.vehicles ?? [];
    const wantsVehicle = action === 'diesel' || action === 'odometer';
    return {
      tripId: initialTripId || (trip ? String(trip.id) : ''),
      vehicleId: !wantsVehicle ? '' : trip?.vehicle_id ? String(trip.vehicle_id) : vehicles.length === 1 ? String(vehicles[0].id) : '',
    };
  });
  const [original] = useState<EntryValues>(() => {
    const blank: EntryValues = {
      tripId: start.tripId, vehicleId: start.vehicleId, driverId: '', origin: '', destination: '', pumpId: '', categoryId: '', litres: '', rate: '', odometer: '', amount: '',
      date: localDate(new Date()), name: '', description: '', notes: '', payment: 'cash', fullTank: false,
    };
    if (!correction) return blank;
    const saved = valuesFromEntry(correction);
    // A trip made on this phone is referred to by its record id until the server numbers it.
    if (saved.tripId?.startsWith('uuid:')) {
      const state = useSyncStore.getState();
      const made = state.bootstrap ? tripsAfterQueue(state.bootstrap, state.queue).find((trip) => trip.clientUuid === saved.tripId?.slice(5)) : undefined;
      saved.tripId = made ? String(made.id) : '';
    }
    return { ...blank, ...saved, date: saved.date || blank.date };
  });
  const [values, setValues] = useState<EntryValues>(original);
  const [file, setFile] = useState<PickedDocument | null>(null);
  // Read as soon as it is chosen: Android may clear the app cache before the entry is saved.
  const contents = useRef<Promise<OfflineReceipt> | null>(null);
  const chooseFile = (next: PickedDocument | null) => {
    contents.current = next ? receiptOf(next, action === 'diesel' ? 'diesel_receipt' : 'expense_receipt') : null;
    contents.current?.catch(() => {
      setFile(null);
      setNotice(t('sync.saveFailed'));
    });
    setNotice('');
    setFile(next);
  };
  const [notice, setNotice] = useState('');
  const [saving, setSaving] = useState(false);
  const [reading, setReading] = useState(false);
  const amountRef = useRef<AppInputHandle>(null);
  const dirty = correction ? JSON.stringify(values) !== JSON.stringify(original) : file !== null || [values.tripId === start.tripId ? '' : values.tripId, values.vehicleId === start.vehicleId ? '' : values.vehicleId, values.litres, values.rate ?? '', values.odometer, values.amount, values.notes, values.driverId, values.origin, values.destination].some((value) => value !== '');
  const guard = useUnsavedGuard(dirty);
  const set = <K extends keyof EntryValues>(key: K) => (value: EntryValues[K]) => setValues((current) => ({ ...current, [key]: value }));
  const header = { title: correction ? t('sync.correctTitle') : t(`sync.action.${action}`), subtitle: correction ? t(`sync.action.${action}`) : t('sync.savedHere'), icon: 'offline' as const, fallback: '/(app)/sync' as const };
  // The field the refusal is about is marked until the person changes it.
  const wrong = correction ? refusalField(correction) : null;
  const flag = (key: 'odometer' | 'litres' | 'rate' | 'amount' | 'date') => (wrong === key && values[key] === original[key] ? t('sync.fixThis') : undefined);

  if (!authenticated || !offlineActions(permissions).includes(action)) {
    return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  }
  if (!available || !bootstrap) {
    return (
      <AppScreen scroll header={header}>
        <InfoNote text={available === false ? t('offline.encryptionBlocked') : t('sync.needOnceOnline')} />
      </AppScreen>
    );
  }

  const trips = tripsAfterQueue(bootstrap, queue);
  const vehicleName = (id: number | null) => bootstrap.masters.vehicles.find((vehicle) => vehicle.id === id)?.registration_number ?? '';
  const tripOptions = trips
    .filter((trip) => (action === 'trip' ? trip.status === 'assigned' || trip.status === 'in_progress' : true))
    .filter((trip) => action !== 'diesel' || !values.vehicleId || String(trip.vehicle_id) === values.vehicleId)
    .map((trip) => ({ id: String(trip.id), label: [trip.clientUuid ? t('sync.newTripNumber', { n: -trip.id }) : trip.number || t('sync.tripNumber', { id: trip.id }), vehicleName(trip.vehicle_id), valueLabel(t, trip.status)].filter(Boolean).join(' · ') }));
  const vehicleOptions = bootstrap.masters.vehicles.map((vehicle) => ({ id: String(vehicle.id), label: vehicle.registration_number }));
  const category = bootstrap.masters.expense_categories.find((item) => String(item.id) === values.categoryId);
  const chosenTrip = trips.find((trip) => String(trip.id) === values.tripId);

  // A pump with no rate on file takes the rate on the bill; otherwise the server uses the pump's rate for that date.
  const chosenPump = bootstrap.masters.fuel_pumps.find((pump) => String(pump.id) === values.pumpId);
  const pumpRate = chosenPump?.current_diesel_rate ?? '';
  // The rate on the bill is always kept with the entry; the pump's rate is only a suggestion.
  const choosePump = (id: string) => setValues((current) => {
    const before = bootstrap.masters.fuel_pumps.find((pump) => String(pump.id) === current.pumpId)?.current_diesel_rate ?? '';
    const next = bootstrap.masters.fuel_pumps.find((pump) => String(pump.id) === id)?.current_diesel_rate ?? '';
    const untouched = !current.rate || current.rate === before;
    return { ...current, pumpId: id, rate: untouched ? next : current.rate };
  });
  const save = () => {
    if (action === 'diesel' && !(values.rate ?? '').trim()) {
      setNotice(t('validation.required'));
      return;
    }
    const built = buildEntry(action, values, trips, new Date());
    if ('problem' in built) {
      setNotice(t(built.problem));
      return;
    }
    if (category && action === 'expense' && ((category.requires_custom_name && !values.name.trim()) || (category.requires_description && !values.description.trim()))) {
      setNotice(t('validation.required'));
      return;
    }
    setNotice('');
    sendOnce((done) => {
      setSaving(true);
      void (async () => {
        const db = appDatabaseExecutor();
        const scope = currentScope();
        if (!db || !scope) throw new Error('unavailable');
        if (correction) {
          const changed = await correctEntry(db, scope, correction.operation_uuid, Crypto.randomUUID(), built.payload);
          await load();
          if (!changed) {
            setNotice(t('sync.cannotCorrect'));
            return;
          }
          void sync();
          showQueued(t('sync.correctedSaved'));
          // Back to the list: the review screen of the old send id has nothing left to show.
          guard.leave(() => router.replace('/(app)/sync'));
          return;
        }
        const receipt = contents.current ? await contents.current : null;
        await queueEntry(db, scope, {
          operationUuid: Crypto.randomUUID(),
          clientEntityUuid: Crypto.randomUUID(),
          type: built.type,
          payload: built.payload,
          dependsOn: built.dependsOn,
          receipt,
          createdAt: new Date().toISOString(),
        });
        if (file) removeTemporary(file);
        await load();
        if (built.type === 'trip.complete') await reconcileTracking().catch(() => undefined);
        void sync();
        showQueued(t('common.queuedOffline'));
        guard.leave(() => router.back());
      })()
        .catch(() => setNotice(t('sync.saveFailed')))
        .finally(() => {
          setSaving(false);
          done();
        });
    });
  };

  return (
    <RequiredCheck notice={notice}>
    <AppScreen
      art="offline"
      scroll
      header={header}
      footer={
        <>
          {notice ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{notice}</AppText> : null}
          <AppButton label={correction ? t('sync.saveAndSend') : t('sync.saveToQueue')} trailing="›" loading={saving || reading} onPress={save} />
        </>
      }
    >
      {correction ? <AppCard><FormError text={[t(refusalKey(correction)), correction.error_message ?? ''].filter(Boolean).join('\n')} /></AppCard> : null}
      <AppCard style={{ gap: layout.stackGap }}>
        {action === 'diesel' || action === 'odometer' || action === 'newTrip' ? <SelectInput searchable required={action !== 'newTrip' || Boolean(values.driverId)} label={t('ops.vehicle')} value={values.vehicleId} onChange={set('vehicleId')} options={vehicleOptions} emptyText={t('ops.noVehicle')} /> : null}
        {action === 'newTrip' ? (
          <>
            <SelectInput searchable required={Boolean(values.vehicleId)} label={t('ops.driver')} value={values.driverId} onChange={set('driverId')} options={(bootstrap.masters.drivers ?? []).map((driver) => ({ id: String(driver.id), label: driver.name }))} />
            <DateField required label={t('ops.startDate')} value={values.date} onChange={set('date')} />
          </>
        ) : null}
        {action !== 'odometer' && action !== 'newTrip' ? <SelectInput required={action !== 'diesel'} label={action === 'diesel' ? t('sync.tripOptional') : t('accounts.pick.trip')} value={values.tripId} onChange={set('tripId')} options={tripOptions} emptyText={t('sync.noTrips')} /> : null}
        {action === 'trip' && chosenTrip ? <InfoNote text={t(chosenTrip.status === 'assigned' ? 'sync.willStart' : 'sync.willComplete')} /> : null}
        {action === 'diesel' ? (
          <>
            <SelectInput searchable required label={t('ops.pump')} value={values.pumpId} onChange={choosePump} options={bootstrap.masters.fuel_pumps.map((pump) => ({ id: String(pump.id), label: pump.name }))} />
            <AppInput required label={t('ops.dieselLitres')} error={flag('litres')} value={values.litres} onChangeText={set('litres')} keyboardType="decimal-pad" />
            <AppInput required label={t('entry.billRate')} error={flag('rate')} helper={chosenPump && !pumpRate ? t('entry.firstBill') : undefined} value={values.rate ?? ''} onChangeText={set('rate')} keyboardType="decimal-pad" />
          </>
        ) : null}
        {action === 'load' ? (
          <>
            <AppInput required label={t('ops.origin')} value={values.origin} onChangeText={set('origin')} />
            <AppInput required label={t('ops.destination')} value={values.destination} onChangeText={set('destination')} />
          </>
        ) : null}
        {action === 'trip' || action === 'diesel' || action === 'odometer' ? <AppInput required={action !== 'trip'} label={t('entry.meter')} error={flag('odometer')} value={values.odometer} onChangeText={set('odometer')} keyboardType="decimal-pad" /> : null}
        {action === 'expense' ? (
          <>
            <CategoryShortcuts categories={bootstrap.masters.expense_categories.map((item) => ({ id: item.id, label: item.name, code: item.code }))} value={values.categoryId} onChange={set('categoryId')} onPicked={() => { if (!values.amount) setTimeout(() => amountRef.current?.focus(), 250); }} />
            <AppInput ref={amountRef} required label={t('entry.howMuch')} error={flag('amount')} value={values.amount} onChangeText={set('amount')} keyboardType="decimal-pad" />
            {category?.requires_custom_name ? <AppInput required label={t('ops.expenseName')} value={values.name} onChangeText={set('name')} /> : null}
            {category?.requires_description ? <AppInput required label={t('ops.description')} value={values.description} onChangeText={set('description')} /> : null}
          </>
        ) : null}
        {action === 'diesel' || action === 'expense' ? <DateField required clearable={false} label={t('ops.entryDate')} error={flag('date')} value={values.date} onChange={set('date')} /> : null}
        {action === 'diesel' ? (
          <>
            <FilterBar value={values.payment} onChange={set('payment')} options={[{ id: 'cash', label: t('ops.cash') }, { id: 'credit', label: t('ops.credit') }]} />
            <FilterBar value={values.fullTank ? '1' : '0'} onChange={(id) => set('fullTank')(id === '1')} options={[{ id: '0', label: t('ops.notFull') }, { id: '1', label: t('ops.full') }]} />
          </>
        ) : null}
      </AppCard>
      {action === 'newTrip' || action === 'load' ? (
        <AppCard>
          <AppInput label={t('ops.notes')} value={values.notes} onChangeText={set('notes')} />
        </AppCard>
      ) : null}
      {action === 'diesel' || action === 'expense' ? (
        <>
          <AppCard>
            {correction ? <AppText>{t(correction.attachments > 0 ? 'sync.receiptKept' : 'sync.noReceipt')}</AppText> : <AttachmentField file={file} onChange={chooseFile} onBusyChange={setReading} />}
          </AppCard>
          <MoreSection label={t('entry.moreDetails')} summary={values.notes}>
            {action === 'expense' && !category?.requires_custom_name ? <AppInput label={t('ops.expenseName')} value={values.name} onChangeText={set('name')} /> : null}
            {action === 'expense' && !category?.requires_description ? <AppInput label={t('ops.description')} value={values.description} onChangeText={set('description')} /> : null}
            <AppInput label={t('ops.notes')} value={values.notes} onChangeText={set('notes')} />
          </MoreSection>
        </>
      ) : null}
      <InfoNote text={t('sync.checkedOnSend')} />
      {guard.dialog}
    </AppScreen>
    </RequiredCheck>
  );
}
