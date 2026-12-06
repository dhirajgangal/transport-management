import { RequiredCheck } from '@/components/FieldParts';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppInput } from '@/components/AppInput';
import { AppText } from '@/components/AppText';
import { BottomSheet } from '@/components/BottomSheet';
import { ConfirmationDialog } from '@/components/ConfirmationDialog';
import { DateField } from '@/components/DateField';
import { ErrorState } from '@/components/ErrorState';
import { FilterBar } from '@/components/FilterBar';
import { ListGroup, ListItem } from '@/components/ListItem';
import { SectionHeader } from '@/components/SectionHeader';
import { SelectInput, type SelectOption } from '@/components/SelectInput';
import { showSuccess } from '@/components/Toast';
import { collectionOf } from '@/features/masters/contract';
import type { NamedOption } from '@/features/masters/masterApi';
import { mutationRefusedOffline, textOf } from '@/features/operations/contract';
import { PlaceFields } from '@/features/operations/LoadSheet';
import { readClassified } from '@/features/operations/operationsApi';
import { changedFields, placeFields, toOptions } from '@/features/operations/places';
import { useSendOnce } from '@/features/shared/useSendOnce';
import { tenantKey } from '@/session/identityBoundary';
import { useOperationRequest } from '@/session/useOperationRequest';
import { useTenantScope } from '@/session/useTenantScope';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { useTheme } from '@/theme/ThemeProvider';
import { formatBusinessDate } from '@/utils/money';

type Row = Record<string, unknown>;
const stopKey = { load: 'ops.stopLoad', unload: 'ops.stopUnload', other: 'ops.stopOther' } as const;
const day = (row: Row, key: string) => textOf(row, key).slice(0, 10);

/** Intermediate halts of the trip. Writing needs trip management; a closed trip is read-only. */
export function StopsSection({ tripId, loads, options, canWrite, onDirty }: {
  tripId: number;
  loads: Row[];
  options?: Record<string, NamedOption[]>;
  canWrite: boolean;
  onDirty: (dirty: boolean) => void;
}) {
  const { t } = useTranslation();
  const locale = usePreferenceStore((state) => state.locale);
  const client = useQueryClient();
  const { userId, companyId, authenticated } = useTenantScope();
  const [editing, setEditing] = useState<Row | 'new' | null>(null);
  const key = tenantKey({ userId, companyId }, 'trip-stops', tripId);
  const stops = useQuery({
    queryKey: key,
    enabled: authenticated,
    queryFn: async ({ signal }) => {
      const response = await api.request<Row>({ method: 'GET', path: `/trips/${tripId}/stops`, signal });
      return collectionOf(response.data, 'stops');
    },
    retry: false,
  });
  const rows = [...(stops.data ?? [])].sort((a, b) => Number(a.sequence) - Number(b.sequence));
  const close = () => {
    setEditing(null);
    onDirty(false);
  };
  return (
    <>
      <SectionHeader title={t('ops.stops')} />
      {stops.isError ? <ErrorState onRetry={() => { void stops.refetch(); }} /> : null}
      {stops.isSuccess && rows.length === 0 ? <AppText muted>{t('ops.noStops')}</AppText> : null}
      {rows.length > 0 ? (
        <ListGroup>
          {rows.map((stop) => {
            const kind = textOf(stop, 'stop_type') as keyof typeof stopKey;
            const date = day(stop, 'arrived_at') || day(stop, 'planned_at');
            return (
              <ListItem
                key={textOf(stop, 'id')}
                icon="route"
                title={`${textOf(stop, 'sequence')}. ${textOf(stop, 'location_name_snapshot') || '—'}`}
                subtitle={[stopKey[kind] ? t(stopKey[kind]) : kind, date ? formatBusinessDate(date, locale) : ''].filter(Boolean).join(' · ')}
                onPress={canWrite ? () => setEditing(stop) : undefined}
              />
            );
          })}
        </ListGroup>
      ) : null}
      {canWrite ? <AppButton label={t('ops.addStop')} variant="secondary" onPress={() => setEditing('new')} /> : null}
      {editing && canWrite ? (
        <StopSheet
          tripId={tripId}
          stop={editing === 'new' ? null : editing}
          nextSequence={rows.reduce((max, row) => Math.max(max, Number(row.sequence) || 0), 0) + 1}
          places={toOptions(options?.locations)}
          loads={loads.map((load) => ({ id: textOf(load, 'id'), label: `${textOf(load, 'sequence')}. ${textOf(load, 'origin_name_snapshot')} → ${textOf(load, 'destination_name_snapshot')}` }))}
          onDirty={onDirty}
          onClose={close}
          onSaved={async () => {
            close();
            await client.invalidateQueries({ queryKey: key });
          }}
        />
      ) : null}
    </>
  );
}

function StopSheet({ tripId, stop, nextSequence, places, loads, onClose, onSaved, onDirty }: {
  tripId: number;
  stop: Row | null;
  nextSequence: number;
  places: SelectOption[];
  loads: SelectOption[];
  onClose: () => void;
  onSaved: () => Promise<void>;
  onDirty: (dirty: boolean) => void;
}) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const online = useConnectivityStore((state) => state.online);
  const saved: Row = stop ?? {};
  const original = { planned_at: day(saved, 'planned_at'), arrived_at: day(saved, 'arrived_at'), departed_at: day(saved, 'departed_at') };
  const [form, setForm] = useState<Record<string, string>>({
    stop_type: textOf(saved, 'stop_type') || 'load',
    location_id: textOf(saved, 'location_id'),
    location_name_snapshot: textOf(saved, 'location_name_snapshot'),
    trip_load_id: textOf(saved, 'trip_load_id'),
    address: textOf(saved, 'address'),
    notes: textOf(saved, 'notes'),
    ...original,
  });
  const [notice, setNotice] = useState('');
  const [removing, setRemoving] = useState(false);
  const [submit] = useOperationRequest();
  const sendOnce = useSendOnce();
  const set = (name: string) => (value: string) => {
    setForm((current) => ({ ...current, [name]: value }));
    onDirty(true);
  };
  const save = useMutation({
    mutationFn: async () => {
      const body: Record<string, string> = {
        stop_type: form.stop_type,
        ...placeFields('location_id', 'location_name_snapshot', form.location_id, form.location_name_snapshot),
      };
      for (const name of ['trip_load_id', 'address', 'notes', 'planned_at', 'arrived_at', 'departed_at']) {
        if (form[name].trim()) body[name] = form[name].trim();
      }
      if (!stop) {
        return submit({ method: 'POST', path: `/trips/${tripId}/stops`, body: { ...body, sequence: String(nextSequence) } });
      }
      // The saved timestamps carry a time of day; an untouched date must not overwrite it.
      return api.request({ method: 'PATCH', path: `/trips/${tripId}/stops/${textOf(stop, 'id')}`, body: changedFields(body, { ...stop, ...original }) });
    },
    onSuccess: async () => {
      showSuccess(t('common.saved'));
      await onSaved();
    },
  });
  const remove = useMutation({
    mutationFn: () => api.request({ method: 'DELETE', path: `/trips/${tripId}/stops/${textOf(saved, 'id')}` }),
    onSuccess: async () => {
      showSuccess(t('common.saved'));
      await onSaved();
    },
  });
  const failure = notice || readClassified(save.error ?? remove.error)?.message;
  return (
    <RequiredCheck notice={notice}>
    <BottomSheet
      visible
      title={t(stop ? 'ops.editStop' : 'ops.addStop')}
      onClose={onClose}
      footer={
        <>
          {failure ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{failure}</AppText> : null}
          <AppButton label={t(stop ? 'ops.save' : 'ops.addStop')} loading={save.isPending} onPress={() => {
            if (mutationRefusedOffline(online)) {
              setNotice(t('ops.offline'));
              return;
            }
            if (!form.location_id && !form.location_name_snapshot.trim()) {
              setNotice(t('validation.required'));
              return;
            }
            setNotice('');
            sendOnce((done) => save.mutate(undefined, { onSettled: done }));
          }} />
        </>
      }
    >
      <FilterBar value={form.stop_type} onChange={set('stop_type')} options={(['load', 'unload', 'other'] as const).map((id) => ({ id, label: t(stopKey[id]) }))} />
      <PlaceFields required label={t('ops.stopPlace')} nameLabel={t('ops.stopPlaceName')} places={places} id={form.location_id} name={form.location_name_snapshot} onId={set('location_id')} onName={set('location_name_snapshot')} />
      {loads.length > 0 ? <SelectInput label={t('ops.stopForLoad')} value={form.trip_load_id} onChange={set('trip_load_id')} options={loads} /> : null}
      <AppInput label={t('ops.address')} value={form.address} onChangeText={set('address')} />
      <DateField label={t('ops.plannedOn')} value={form.planned_at} onChange={set('planned_at')} />
      <DateField label={t('ops.arrivedOn')} value={form.arrived_at} onChange={set('arrived_at')} />
      <DateField label={t('ops.departedOn')} value={form.departed_at} onChange={set('departed_at')} />
      <AppInput label={t('ops.notes')} value={form.notes} onChangeText={set('notes')} />
      {stop ? <AppButton label={t('ops.removeStop')} variant="dangerSoft" loading={remove.isPending} onPress={() => setRemoving(true)} /> : null}
      <ConfirmationDialog
        visible={removing}
        title={t('ops.removeStop')}
        body={t('ops.removeStopBody')}
        rows={[{ label: t('ops.stopPlace'), value: textOf(saved, 'location_name_snapshot') }]}
        confirmLabel={t('ops.removeStop')}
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
