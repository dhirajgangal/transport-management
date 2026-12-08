import { RequiredCheck } from '@/components/FieldParts';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useMutation } from '@tanstack/react-query';

import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppInput } from '@/components/AppInput';
import { AppText } from '@/components/AppText';
import { BottomSheet } from '@/components/BottomSheet';
import { ConfirmationDialog } from '@/components/ConfirmationDialog';
import { DateField } from '@/components/DateField';
import { FactRows } from '@/components/FactRows';
import { FilterBar } from '@/components/FilterBar';
import { SelectInput } from '@/components/SelectInput';
import { showSuccess } from '@/components/Toast';
import type { NamedOption } from '@/features/masters/masterApi';
import { mutationRefusedOffline, textOf } from '@/features/operations/contract';
import { readClassified } from '@/features/operations/operationsApi';
import { changedFields, placeFields, toOptions } from '@/features/operations/places';
import { useSendOnce } from '@/features/shared/useSendOnce';
import { problemText } from '@/features/shared/problem';
import { useServerErrors } from '@/features/shared/useServerErrors';
import { typedNumber } from '@/utils/typedNumber';
import { useOperationRequest } from '@/session/useOperationRequest';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { useTenantScope } from '@/session/useTenantScope';
import { canManageMasters } from '@/features/masters/contract';
import { LocationSelect } from '@/features/operations/LocationSelect';
import { useTheme } from '@/theme/ThemeProvider';
import { formatInr } from '@/utils/money';

type Basis = 'fixed' | 'quantity_rate' | 'distance_rate';
type Row = Record<string, unknown>;

/**
 * Adds or edits one load. Mounted only while open, so it always starts from the saved row.
 * The server calculates freight; this sheet only sends the inputs and shows the server's quote.
 */
export function LoadSheet({ tripId, load, number, canDelete, driver, options, onClose, onSaved, onDirty }: {
  tripId: number;
  /** null adds a new load. */
  load: Row | null;
  /** The place a new load takes, so a refusal is clearly about that one. */
  number?: number;
  canDelete: boolean;
  /** Drivers enter the route and cargo; freight and party stay with the office. */
  driver: boolean;
  options?: Record<string, NamedOption[]>;
  onClose: () => void;
  onSaved: () => Promise<void>;
  onDirty: (dirty: boolean) => void;
}) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const online = useConnectivityStore((state) => state.online);
  const saved = load ?? {};
  const [form, setForm] = useState<Record<string, string>>(() => {
    const read = (key: string) => textOf(saved, key);
    return {
      party_id: read('party_id'),
      material_id: read('material_id'),
      origin_location_id: read('origin_location_id'),
      origin_name_snapshot: read('origin_name_snapshot'),
      destination_location_id: read('destination_location_id'),
      destination_name_snapshot: read('destination_name_snapshot'),
      freight_basis: read('freight_basis') || 'fixed',
      freight_amount: read('freight_amount'),
      quantity: read('quantity'),
      unit: read('unit'),
      rate: read('rate'),
      distance_km: read('distance_km'),
      loading_date: read('loading_date'),
      unloading_date: read('unloading_date'),
      loading_details: read('loading_details'),
      unloading_details: read('unloading_details'),
      is_empty_travel: read('is_empty_travel') === 'true' ? '1' : '0',
    };
  });
  const [notice, setNotice] = useState('');
  const [quote, setQuote] = useState('');
  const [removing, setRemoving] = useState(false);
  const [submit] = useOperationRequest();
  const sendOnce = useSendOnce();
  const set = (key: string) => (value: string) => {
    setForm((current) => ({ ...current, [key]: value }));
    setQuote('');
    onDirty(true);
  };
  const basis = form.freight_basis as Basis;
  const empty = form.is_empty_travel === '1';
  const calculated = basis !== 'fixed';

  const body = (): Record<string, string | boolean> => {
    const next: Record<string, string | boolean> = {
      ...placeFields('origin_location_id', 'origin_name_snapshot', form.origin_location_id, form.origin_name_snapshot),
      ...placeFields('destination_location_id', 'destination_name_snapshot', form.destination_location_id, form.destination_name_snapshot),
      is_empty_travel: empty,
    };
    const keys = ['material_id', 'quantity', 'unit', 'loading_date', 'unloading_date', 'loading_details', 'unloading_details'];
    if (!driver && !empty) {
      keys.push('party_id');
      if (basis === 'fixed' && form.freight_amount.trim()) keys.push('freight_amount', 'freight_basis');
      if (calculated) keys.push('freight_basis', 'rate', basis === 'distance_rate' ? 'distance_km' : 'quantity');
    }
    for (const key of keys) {
      if (form[key]?.trim()) next[key] = ['freight_amount', 'quantity', 'rate', 'distance_km'].includes(key) ? typedNumber(form[key].trim()) : form[key].trim();
    }
    return next;
  };

  const save = useMutation({
    mutationFn: async () => {
      if (!load) {
        return submit({ method: 'POST', path: `/trips/${tripId}/loads`, body: body() });
      }
      const next = body();
      const changes = changedFields(next, { ...load, is_empty_travel: textOf(load, 'is_empty_travel') });
      // A recalculation needs the whole set of inputs, not only the one that changed.
      if (calculated && ['freight_basis', 'rate', 'quantity', 'distance_km'].some((key) => key in changes)) {
        for (const key of ['freight_basis', 'rate', 'quantity', 'distance_km']) {
          if (key in next) changes[key] = next[key];
        }
      }
      return api.request({ method: 'PATCH', path: `/trips/${tripId}/loads/${textOf(load, 'id')}`, body: changes });
    },
    onSuccess: async () => {
      showSuccess(t(load ? 'common.saved' : 'ops.loadAdded'));
      await onSaved();
    },
  });
  const remove = useMutation({
    mutationFn: () => api.request({ method: 'DELETE', path: `/trips/${tripId}/loads/${textOf(saved, 'id')}` }),
    onSuccess: async () => {
      showSuccess(t('common.saved'));
      await onSaved();
    },
  });
  const calculate = useMutation({
    mutationFn: async () => {
      const response = await api.request<{ quote: { freight_amount: string } }>({
        method: 'POST',
        path: '/freight/quote',
        body: { freight_basis: basis, rate: typedNumber(form.rate.trim()), ...(basis === 'distance_rate' ? { distance_km: typedNumber(form.distance_km.trim()) } : { quantity: typedNumber(form.quantity.trim()) }) },
      });
      return response.data.quote.freight_amount;
    },
    onSuccess: setQuote,
  });

  const missingInputs = calculated && !empty && !driver && (!form.rate.trim() || !(basis === 'distance_rate' ? form.distance_km : form.quantity).trim());
  const guard = (): boolean => {
    if (mutationRefusedOffline(online)) {
      setNotice(t('ops.offline'));
      return false;
    }
    setNotice('');
    return true;
  };
  const refused = save.error ?? remove.error ?? calculate.error;
  const fieldError = useServerErrors(refused, form);
  const labels: Record<string, string> = {
    party_id: t('ops.party'), material_id: t('ops.material'),
    origin_location_id: t('ops.origin'), origin_name_snapshot: t('ops.originName'),
    destination_location_id: t('ops.destination'), destination_name_snapshot: t('ops.destinationName'),
    freight_amount: t('ops.freight'), quantity: t('ops.quantity'), unit: t('ops.unitLabel'), distance_km: t('ops.distanceKm'),
    rate: t(basis === 'distance_rate' ? 'ops.ratePerKm' : 'ops.ratePerUnit'),
    loading_date: t('ops.loadingDate'), loading_details: t('ops.loading'),
    unloading_date: t('ops.unloadingDate'), unloading_details: t('ops.unloading'),
  };
  const classified = readClassified(refused);
  const failure = notice || (classified ? problemText(classified, labels, fieldError) : '');
  const title = load ? `${t('ops.editLoad')} ${textOf(load, 'sequence')}` : number ? `${t('ops.addLoad')} ${number}` : t('ops.addLoad');

  return (
    <RequiredCheck notice={notice}>
    <BottomSheet
      visible
      title={title}
      onClose={onClose}
      footer={
        <>
          {failure ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{failure}</AppText> : null}
          <AppButton
            label={load ? t('ops.save') : t('ops.addLoad')}
            loading={save.isPending}
            onPress={() => {
              if (!guard()) return;
              const next = body();
              if (!(next.origin_location_id || next.origin_name_snapshot) || !(next.destination_location_id || next.destination_name_snapshot) || missingInputs) {
                setNotice(t('validation.required'));
                return;
              }
              sendOnce((done) => save.mutate(undefined, { onSettled: done }));
            }}
          />
        </>
      }
    >
      <FilterBar value={form.is_empty_travel} onChange={set('is_empty_travel')} options={[{ id: '0', label: t('ops.loaded') }, { id: '1', label: t('ops.emptyTravel') }]} />
      {!driver && !empty ? <SelectInput searchable label={t('ops.party')} error={fieldError('party_id')} value={form.party_id} onChange={set('party_id')} options={toOptions(options?.parties)} /> : null}
      {!driver ? <SelectInput searchable label={t('ops.material')} error={fieldError('material_id')} value={form.material_id} onChange={set('material_id')} options={toOptions(options?.materials)} /> : null}
      {(['origin', 'destination'] as const).map((end) => (
        <PlaceFields required
          key={end}
          label={t(end === 'origin' ? 'ops.origin' : 'ops.destination')}
          nameLabel={t(end === 'origin' ? 'ops.originName' : 'ops.destinationName')}
          places={driver ? [] : toOptions(options?.locations)}
          id={form[`${end}_location_id`]}
          name={form[`${end}_name_snapshot`]}
          onId={set(`${end}_location_id`)}
          onName={set(`${end}_name_snapshot`)}
          error={fieldError(`${end}_location_id`)}
          nameError={fieldError(`${end}_name_snapshot`)}
        />
      ))}
      {!driver && !empty ? (
        <>
          <AppText variant="label">{t('ops.freightBasis')}</AppText>
          <FilterBar value={basis} onChange={set('freight_basis')} options={[{ id: 'fixed', label: t('ops.basisFixed') }, { id: 'quantity_rate', label: t('ops.basisQuantity') }, { id: 'distance_rate', label: t('ops.basisDistance') }]} />
          {basis === 'fixed' ? <AppInput label={t('ops.freight')} error={fieldError('freight_amount')} value={form.freight_amount} onChangeText={set('freight_amount')} keyboardType="decimal-pad" /> : null}
        </>
      ) : null}
      <AppInput required={!driver && !empty && calculated && basis !== 'distance_rate'} label={t('ops.quantity')} error={fieldError('quantity')} value={form.quantity} onChangeText={set('quantity')} keyboardType="decimal-pad" />
      <AppInput label={t('ops.unitLabel')} error={fieldError('unit')} value={form.unit} onChangeText={set('unit')} />
      {!driver && !empty && basis === 'distance_rate' ? <AppInput required={calculated} label={t('ops.distanceKm')} error={fieldError('distance_km')} value={form.distance_km} onChangeText={set('distance_km')} keyboardType="decimal-pad" /> : null}
      {!driver && !empty && calculated ? (
        <>
          <AppInput required label={t(basis === 'distance_rate' ? 'ops.ratePerKm' : 'ops.ratePerUnit')} error={fieldError('rate')} value={form.rate} onChangeText={set('rate')} keyboardType="decimal-pad" />
          <AppButton label={t('ops.calculateFreight')} variant="secondary" loading={calculate.isPending} onPress={() => {
            if (!guard()) return;
            if (missingInputs) {
              setNotice(t('validation.required'));
              return;
            }
            calculate.mutate();
          }} />
          {quote ? <FactRows facts={[{ label: t('ops.calculatedFreight'), value: formatInr(quote) }]} /> : null}
        </>
      ) : null}
      <DateField label={t('ops.loadingDate')} error={fieldError('loading_date')} value={form.loading_date} onChange={set('loading_date')} />
      <AppInput label={t('ops.loading')} error={fieldError('loading_details')} value={form.loading_details} onChangeText={set('loading_details')} />
      <DateField label={t('ops.unloadingDate')} error={fieldError('unloading_date')} value={form.unloading_date} onChange={set('unloading_date')} />
      <AppInput label={t('ops.unloading')} error={fieldError('unloading_details')} value={form.unloading_details} onChangeText={set('unloading_details')} />
      {load && canDelete ? <AppButton label={t('ops.removeLoad')} variant="dangerSoft" loading={remove.isPending} onPress={() => { if (guard()) setRemoving(true); }} /> : null}
      <ConfirmationDialog
        visible={removing}
        title={t('ops.removeLoad')}
        body={t('ops.removeLoadBody')}
        rows={[{ label: t('ops.loads'), value: `${textOf(saved, 'origin_name_snapshot')} → ${textOf(saved, 'destination_name_snapshot')}` }]}
        confirmLabel={t('ops.removeLoad')}
        tone="danger"
        onCancel={() => setRemoving(false)}
        onConfirm={() => {
          setRemoving(false);
          if (!remove.isPending) remove.mutate();
        }}
      />
    </BottomSheet>
    </RequiredCheck>
  );
}

/** A saved location, or a typed name when the place is not in the list. */
export function PlaceFields({ required, label, nameLabel, places, id, name, onId, onName, error, nameError }: {
  required?: boolean;
  label: string;
  nameLabel: string;
  places: { id: string; label: string }[];
  id: string;
  name: string;
  onId: (value: string) => void;
  onName: (value: string) => void;
  error?: string;
  nameError?: string;
}) {
  const { role, permissions } = useTenantScope();
  const online = useConnectivityStore((state) => state.online);
  const canAdd = canManageMasters(role, permissions);
  // A driver has no place list; anyone who can add places gets the selector even when none are saved yet.
  const selector = places.length > 0 || canAdd;
  return (
    <>
      {selector ? <LocationSelect error={error} required={required && !name} label={label} value={id} onChange={onId} fallback={places} canAdd={canAdd} /> : null}
      {id && selector ? null : canAdd && online ? null : <AppInput error={nameError} required={required} label={nameLabel} value={name} onChangeText={onName} />}
    </>
  );
}
