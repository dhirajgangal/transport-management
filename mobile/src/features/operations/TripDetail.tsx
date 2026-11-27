import { useState } from 'react';
import { ScrollView, View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useSafeAreaInsets } from 'react-native-safe-area-context';

import { shouldEndSession } from '@/api/errors';
import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppInput } from '@/components/AppInput';
import { AppText } from '@/components/AppText';
import { ErrorState } from '@/components/ErrorState';
import { LoadingState } from '@/components/LoadingState';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { StatusBadge } from '@/components/StatusBadge';
import { asRecord, collectionOf } from '@/features/masters/contract';
import { loadDropdowns } from '@/features/masters/masterApi';
import { ChoiceChips } from '@/features/operations/ChoiceChips';
import {
  canManageTrips,
  canReadCommercial,
  canReadProfit,
  clientUuidOrOmit,
  compensationQuoteBody,
  MILEAGE_METHODS,
  mutationRefusedOffline,
  newIdempotencyKey,
  orderedLoads,
  textOf,
  tripActionsForRole,
  tripEditable,
  type MileageMethod,
} from '@/features/operations/contract';
import { loadTrip, readClassified } from '@/features/operations/operationsApi';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useTheme } from '@/theme/ThemeProvider';
import { radius } from '@/theme/tokens';
import { formatInr } from '@/utils/money';

const statusKey: Record<string, 'ops.draft' | 'ops.assigned' | 'ops.inProgress' | 'ops.completed' | 'ops.verified' | 'ops.cancelled'> = {
  draft: 'ops.draft',
  assigned: 'ops.assigned',
  in_progress: 'ops.inProgress',
  completed: 'ops.completed',
  verified: 'ops.verified',
  cancelled: 'ops.cancelled',
};

const methodKey: Record<MileageMethod, 'ops.tank' | 'ops.fullTank' | 'ops.purchased'> = {
  tank_balance: 'ops.tank',
  full_tank_to_full_tank: 'ops.fullTank',
  purchased_fuel_estimate: 'ops.purchased',
};

export function TripDetail({ id }: { id: number }) {
  const { t } = useTranslation();
  const router = useRouter();
  const insets = useSafeAreaInsets();
  const { colors } = useTheme();
  const client = useQueryClient();
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const online = useConnectivityStore((state) => state.online);
  const commercial = canReadCommercial(permissions);
  const profit = canReadProfit(permissions);
  const manage = canManageTrips(permissions);
  const trip = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'trip', id, role),
    enabled: authenticated,
    queryFn: ({ signal }) => loadTrip(id, role, signal),
    retry: false,
  });
  const history = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'trip-history', id),
    enabled: authenticated,
    queryFn: async ({ signal }) => {
      const response = await api.request<Record<string, unknown>>({ method: 'GET', path: `/trips/${id}/status-history`, signal });
      return collectionOf(response.data, 'status_history');
    },
    retry: false,
  });
  const settlement = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'trip-settlement', id),
    enabled: authenticated && commercial,
    queryFn: async ({ signal }) => {
      const response = await api.request<Record<string, unknown>>({ method: 'GET', path: `/trips/${id}/advance-settlement`, signal });
      return asRecord(response.data.advance_settlement);
    },
    retry: false,
  });
  const advances = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'trip-advances', id),
    enabled: authenticated && commercial,
    queryFn: async ({ signal }) => {
      const response = await api.request<Record<string, unknown>>({ method: 'GET', path: `/trips/${id}/advances`, signal });
      return collectionOf(response.data, 'advances');
    },
    retry: false,
  });
  const report = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'trip-report', id),
    enabled: authenticated && profit,
    queryFn: async ({ signal }) => {
      const response = await api.request<Record<string, unknown>>({ method: 'GET', path: `/trips/${id}/round-trip-report`, signal });
      return asRecord(response.data.round_trip_report);
    },
    retry: false,
  });
  const options = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'masters-dropdowns'),
    enabled: authenticated && role !== 'driver',
    queryFn: ({ signal }) => loadDropdowns(signal),
    retry: false,
  });

  const record = trip.data;
  const status = record ? textOf(record, 'status') : '';
  const actions = tripActionsForRole(status, role);
  const loads = orderedLoads(Array.isArray(record?.loads) ? (record.loads as Record<string, unknown>[]) : []);
  const [odometer, setOdometer] = useState('');
  const [reason, setReason] = useState('');
  const [vehicleId, setVehicleId] = useState('');
  const [driverId, setDriverId] = useState('');
  const [notice, setNotice] = useState('');
  const [mileage, setMileage] = useState<Partial<Record<MileageMethod, Record<string, unknown>>>>({});
  const [departure, setDeparture] = useState('');
  const [returnDate, setReturnDate] = useState('');
  const [quote, setQuote] = useState<Record<string, unknown> | null>(null);
  const [sequence, setSequence] = useState('');
  const [originName, setOriginName] = useState('');
  const [destinationName, setDestinationName] = useState('');
  const [loadFreight, setLoadFreight] = useState('');
  const [emptyTravel, setEmptyTravel] = useState('0');
  const [advanceAmount, setAdvanceAmount] = useState('');
  const [advanceDate, setAdvanceDate] = useState('');
  const [advanceKind, setAdvanceKind] = useState('initial');
  const [advanceKey, setAdvanceKey] = useState(newIdempotencyKey);

  const act = useMutation({
    mutationFn: async (action: string) => {
      if (action === 'assign') {
        return api.request({ method: 'POST', path: `/trips/${id}/assign`, body: { vehicle_id: Number(vehicleId), driver_id: Number(driverId) } });
      }
      if (action === 'verify') {
        return api.request({ method: 'POST', path: `/trips/${id}/verify`, body: { reason } });
      }
      if (action === 'cancel') {
        return api.request({ method: 'POST', path: `/trips/${id}/cancel`, body: { reason } });
      }
      const path = role === 'driver' ? `/driver/trips/${id}/${action}` : `/trips/${id}/${action}`;
      const body = action === 'start' ? { odometer_start: odometer, reason } : { odometer_end: odometer, reason };
      return api.request({ method: 'POST', path, body });
    },
    onSuccess: async () => {
      setNotice('');
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'trip', id) });
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'trips') });
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'trip-history', id) });
    },
  });

  const addLoad = useMutation({
    mutationFn: async () => {
      const body: Record<string, string | boolean> = {
        sequence: sequence.trim(),
        origin_name_snapshot: originName.trim(),
        destination_name_snapshot: destinationName.trim(),
        is_empty_travel: emptyTravel === '1',
      };
      if (role !== 'driver' && loadFreight.trim() !== '') {
        body.freight_amount = loadFreight.trim();
      }
      return api.request({ method: 'POST', path: `/trips/${id}/loads`, body });
    },
    onSuccess: async () => {
      setOriginName('');
      setDestinationName('');
      setLoadFreight('');
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'trip', id) });
    },
  });

  const addAdvance = useMutation({
    mutationFn: async () => {
      const uuid = clientUuidOrOmit(advanceKey);
      return api.request({
        method: 'POST',
        path: `/trips/${id}/advances`,
        idempotencyKey: advanceKey,
        body: {
          ...(uuid ? { client_uuid: uuid } : {}),
          amount: advanceAmount.trim(),
          advance_date: advanceDate.trim(),
          advance_kind: advanceKind,
          payment_mode: 'cash',
          driver_id: textOf(record ?? {}, 'driver_id'),
        },
      });
    },
    onSuccess: async () => {
      setAdvanceKey(newIdempotencyKey());
      setAdvanceAmount('');
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'trip-advances', id) });
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'trip-settlement', id) });
    },
  });

  if (trip.isLoading) {
    return <View style={{ flex: 1, backgroundColor: colors.background, paddingTop: insets.top }}><LoadingState /></View>;
  }
  if (readClassified(trip.error)?.kind === 'forbidden') {
    return (
      <View style={{ flex: 1, backgroundColor: colors.background, padding: 18, paddingTop: insets.top + 12 }}>
        <PermissionDeniedState onBack={() => router.back()} />
      </View>
    );
  }
  if (!record || trip.isError) {
    return (
      <View style={{ flex: 1, backgroundColor: colors.background, padding: 18, paddingTop: insets.top + 12 }}>
        <ErrorState onRetry={() => { void trip.refetch(); }} />
      </View>
    );
  }

  const actionError = readClassified(act.error);
  const freight = textOf(record, 'freight_amount');
  const reportTotals = asRecord(report.data?.totals);

  return (
    <ScrollView
      keyboardShouldPersistTaps="handled"
      style={{ flex: 1, backgroundColor: colors.background }}
      contentContainerStyle={{ padding: 18, paddingTop: insets.top + 12, paddingBottom: 28 + insets.bottom, gap: 14 }}
    >
      <AppText weight="bold" style={{ fontSize: 28 }}>{textOf(record, 'trip_number') || `#${id}`}</AppText>
      <StatusBadge label={t(statusKey[status] ?? 'ops.draft')} />
      <AppText>{textOf(record, 'vehicle_registration_snapshot')}</AppText>
      {role !== 'driver' ? <AppText muted>{textOf(record, 'driver_name_snapshot')}</AppText> : null}
      <AppText>{[textOf(record, 'origin_name_snapshot'), textOf(record, 'destination_name_snapshot')].filter(Boolean).join(' → ')}</AppText>
      {freight && role !== 'driver' ? <AppText>{t('ops.freight')} {formatInr(freight)}</AppText> : null}
      {notice ? <AppText style={{ color: colors.error }}>{notice}</AppText> : null}
      {actionError && !shouldEndSession(actionError) ? <AppText style={{ color: colors.error }}>{actionError.message}</AppText> : null}

      {manage && tripEditable(status) ? (
        <AppButton label={t('masters.edit')} variant="secondary" onPress={() => router.push(`/(app)/trips/${id}/edit`)} />
      ) : null}
      {actions.includes('assign') ? (
        <View style={{ gap: 8 }}>
          <AppText weight="semibold">{t('ops.assign')}</AppText>
          <ChoiceChips value={vehicleId} onChange={setVehicleId} options={(options.data?.vehicles ?? []).map((item) => ({ id: String(item.id), label: item.label }))} />
          <ChoiceChips value={driverId} onChange={setDriverId} options={(options.data?.drivers ?? []).map((item) => ({ id: String(item.id), label: item.label }))} />
        </View>
      ) : null}
      {actions.includes('start') || actions.includes('complete') ? (
        <AppInput label={actions.includes('start') ? t('ops.odometerStart') : t('ops.odometerEnd')} value={odometer} onChangeText={setOdometer} keyboardType="decimal-pad" />
      ) : null}
      {actions.includes('cancel') || actions.includes('verify') ? <AppInput label={t('ops.reason')} value={reason} onChangeText={setReason} /> : null}
      {actions.map((action) => (
        <AppButton
          key={action}
          label={t(actionLabel(action))}
          disabled={act.isPending}
          onPress={() => {
            if (mutationRefusedOffline(online)) {
              setNotice(t('ops.offline'));
              return;
            }
            act.mutate(action);
          }}
        />
      ))}

      <AppText weight="bold" style={{ fontSize: 20 }}>{t('ops.loads')}</AppText>
      <AppText muted>{t('ops.parentExpense')}</AppText>
      {loads.map((load) => {
        const amount = textOf(load, 'freight_amount');
        return (
          <View key={String(load.id)} style={{ backgroundColor: colors.card, borderRadius: radius.card, borderWidth: 1, borderColor: colors.line, padding: 14, gap: 4 }}>
            <AppText weight="semibold">{textOf(load, 'sequence')}. {textOf(load, 'origin_name_snapshot')} → {textOf(load, 'destination_name_snapshot')}</AppText>
            {textOf(load, 'is_empty_travel') === 'true' ? <AppText muted>{t('ops.emptyTravel')}</AppText> : null}
            {amount && role !== 'driver' ? <AppText>{formatInr(amount)}</AppText> : null}
          </View>
        );
      })}
      {tripEditable(status) ? (
        <View style={{ gap: 8 }}>
          <AppInput label={t('ops.sequence')} value={sequence} onChangeText={setSequence} keyboardType="number-pad" />
          <AppInput label={t('ops.origin')} value={originName} onChangeText={setOriginName} />
          <AppInput label={t('ops.destination')} value={destinationName} onChangeText={setDestinationName} />
          {role !== 'driver' ? <AppInput label={t('ops.freight')} value={loadFreight} onChangeText={setLoadFreight} keyboardType="decimal-pad" /> : null}
          <ChoiceChips value={emptyTravel} onChange={setEmptyTravel} options={[{ id: '0', label: t('ops.loaded') }, { id: '1', label: t('ops.emptyTravel') }]} />
          <AppButton label={t('ops.addLoad')} disabled={addLoad.isPending} onPress={() => {
            if (mutationRefusedOffline(online)) {
              setNotice(t('ops.offline'));
              return;
            }
            addLoad.mutate();
          }} />
          {readClassified(addLoad.error) && !shouldEndSession(readClassified(addLoad.error) as NonNullable<ReturnType<typeof readClassified>>) ? (
            <AppText style={{ color: colors.error }}>{readClassified(addLoad.error)?.message}</AppText>
          ) : null}
        </View>
      ) : null}

      <AppText weight="bold" style={{ fontSize: 20 }}>{t('ops.history')}</AppText>
      {(history.data ?? []).length === 0 ? <AppText muted>{t('ops.noHistory')}</AppText> : history.data?.map((row) => (
        <AppText key={String(row.id)}>{textOf(row, 'from_status') || '—'} → {textOf(row, 'to_status')}</AppText>
      ))}

      <AppText weight="bold" style={{ fontSize: 20 }}>{t('ops.mileage')}</AppText>
      <AppText muted>{t('ops.mileageNote')}</AppText>
      {MILEAGE_METHODS.map((method) => (
        <View key={method} style={{ gap: 6 }}>
          <AppButton
            label={t(methodKey[method])}
            variant="secondary"
            onPress={() => {
              void api.request<Record<string, unknown>>({ method: 'GET', path: `/trips/${id}/fuel-mileage/preview?method=${method}` }).then((response) => {
                const preview = asRecord(response.data.mileage_preview);
                if (preview) {
                  setMileage((current) => ({ ...current, [method]: preview }));
                }
              });
            }}
          />
          {mileage[method] ? <MileageFacts record={mileage[method]} /> : null}
        </View>
      ))}

      <AppText weight="bold" style={{ fontSize: 20 }}>{t('ops.quote')}</AppText>
      <AppText muted>{textOf(quote ?? {}, 'additive_to_monthly_salary') === 'true' ? t('ops.allowanceNote') : t('ops.wageNote')}</AppText>
      <AppInput label={t('ops.departure')} value={departure} onChangeText={setDeparture} placeholder={t('ops.dateHint')} autoCapitalize="none" />
      <AppInput label={t('ops.returnDate')} value={returnDate} onChangeText={setReturnDate} placeholder={t('ops.dateHint')} autoCapitalize="none" />
      <AppButton label={t('ops.quote')} variant="secondary" onPress={() => {
        const body = compensationQuoteBody({ driverId: textOf(record, 'driver_id'), departure, returnDate });
        if (mutationRefusedOffline(online)) {
          setNotice(t('ops.offline'));
          return;
        }
        if (!body) {
          setNotice(t('validation.required'));
          return;
        }
        void api.request<Record<string, unknown>>({ method: 'POST', path: '/driver-compensation/quote', body }).then((response) => {
          setQuote(asRecord(response.data.compensation_quote));
        }).catch((error: unknown) => {
          const classified = readClassified(error);
          if (classified && !shouldEndSession(classified)) {
            setNotice(classified.message);
          }
        });
      }} />
      {quote ? (
        <View style={{ gap: 4 }}>
          <AppText>{t('ops.days')} {textOf(quote, 'days')}</AppText>
          <AppText>{t('ops.rate')} {formatInr(textOf(quote, 'rate'))}</AppText>
          <AppText>{t('ops.amount')} {formatInr(textOf(quote, 'amount'))}</AppText>
        </View>
      ) : null}

      <AppText weight="bold" style={{ fontSize: 20 }}>{t('ops.advances')}</AppText>
      {role === 'driver' || !commercial ? <AppText muted>{t('ops.driverAdvanceHidden')}</AppText> : (
        <View style={{ gap: 8 }}>
          <AppText muted>{t('ops.notExpense')}</AppText>
          {(advances.data ?? []).map((row) => (
            <AppText key={String(row.id)}>{t(textOf(row, 'advance_kind') === 'additional' ? 'ops.additional' : 'ops.initial')} {formatInr(textOf(row, 'amount'))}</AppText>
          ))}
          {settlement.data ? (
            <View style={{ gap: 4 }}>
              <AppText>{t('ops.advanceTotal')} {formatInr(textOf(settlement.data, 'total_advance_amount'))}</AppText>
              <AppText>{t('ops.approvedExpenses')} {formatInr(textOf(settlement.data, 'total_actual_expense_amount'))}</AppText>
              <AppText>{t('ops.reimbursable')} {formatInr(textOf(settlement.data, 'reimbursement_payable_amount'))}</AppText>
              <AppText>{t('ops.recoverable')} {formatInr(textOf(settlement.data, 'outstanding_amount'))}</AppText>
            </View>
          ) : null}
          {manage ? (
            <View style={{ gap: 8 }}>
              <ChoiceChips value={advanceKind} onChange={setAdvanceKind} options={[{ id: 'initial', label: t('ops.initial') }, { id: 'additional', label: t('ops.additional') }]} />
              <AppInput label={t('ops.advanceAmount')} value={advanceAmount} onChangeText={setAdvanceAmount} keyboardType="decimal-pad" />
              <AppInput label={t('ops.advanceDate')} value={advanceDate} onChangeText={setAdvanceDate} placeholder={t('ops.dateHint')} autoCapitalize="none" />
              <AppButton label={t('ops.save')} disabled={addAdvance.isPending} onPress={() => {
                if (mutationRefusedOffline(online)) {
                  setNotice(t('ops.offline'));
                  return;
                }
                addAdvance.mutate();
              }} />
            </View>
          ) : null}
        </View>
      )}

      <AppText weight="bold" style={{ fontSize: 20 }}>{t('ops.report')}</AppText>
      {!profit ? <AppText muted>{t('ops.reportHidden')}</AppText> : reportTotals ? (
        <View style={{ gap: 4 }}>
          <AppText muted>{t('ops.countedOnce')}</AppText>
          {Object.entries(reportTotals).map(([key, value]) => (
            <AppText key={key}>{key}: {typeof value === 'string' ? value : String(value)}</AppText>
          ))}
        </View>
      ) : <AppText muted>{t('ops.emptyBody')}</AppText>}

      <AppButton label={t('ops.addDiesel')} variant="secondary" onPress={() => router.push(`/(app)/diesel/new?trip=${id}`)} />
      <AppButton label={t('ops.addExpense')} variant="secondary" onPress={() => router.push(`/(app)/expenses/new?trip=${id}`)} />
    </ScrollView>
  );
}

function actionLabel(action: string): 'ops.assign' | 'ops.start' | 'ops.complete' | 'ops.verify' | 'ops.cancelTrip' {
  if (action === 'start') return 'ops.start';
  if (action === 'complete') return 'ops.complete';
  if (action === 'verify') return 'ops.verify';
  if (action === 'cancel') return 'ops.cancelTrip';
  return 'ops.assign';
}

function MileageFacts({ record }: { record: Record<string, unknown> }) {
  const { t } = useTranslation();
  const estimated = record.is_estimated === true;
  const status = textOf(record, 'calculation_status');
  return (
    <View style={{ gap: 4 }}>
      <AppText>{estimated ? t('ops.estimated') : t('ops.actual')}</AppText>
      <AppText>{textOf(record, 'measurement_method')}</AppText>
      {status ? <AppText muted>{status}</AppText> : null}
      {textOf(record, 'km_per_litre') ? <AppText>{textOf(record, 'km_per_litre')}</AppText> : <AppText muted>{t('ops.missing')}</AppText>}
      {textOf(record, 'message') ? <AppText muted>{textOf(record, 'message')}</AppText> : null}
    </View>
  );
}
