import { InfoNote } from '@/components/InfoNote';
import { useFeatures } from '@/features/subscription/useFeatures';
import { FieldLabel, RequiredCheck } from '@/components/FieldParts';
import { valueLabel } from '@/features/shared/labels';
import { useOperationRequest } from '@/session/useOperationRequest';
import { useState } from 'react';
import { RefreshControl, View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import type { TFunction } from 'i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { shouldEndSession } from '@/api/errors';
import { HistoryLink } from '@/features/activity/HistoryLink';
import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppScreen } from '@/components/AppScreen';
import { BottomSheet } from '@/components/BottomSheet';
import { ConfirmationDialog } from '@/components/ConfirmationDialog';
import { DateField } from '@/components/DateField';
import { FactRows } from '@/components/FactRows';
import { FilterBar } from '@/components/FilterBar';
import { ListGroup, ListItem } from '@/components/ListItem';
import { SectionHeader } from '@/components/SectionHeader';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { showSuccess } from '@/components/Toast';
import { AppInput } from '@/components/AppInput';
import { AppText } from '@/components/AppText';
import { ErrorState } from '@/components/ErrorState';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { StatusBadge } from '@/components/StatusBadge';
import { asRecord, collectionOf } from '@/features/masters/contract';
import { loadDropdowns } from '@/features/masters/masterApi';
import { advanceTotalsByMode } from '@/features/operations/advanceSummary';
import { ExpenseTotals } from '@/features/operations/expenseApproval';
import { ActionSheet, type SheetAction } from '@/features/shared/ActionSheet';
import { LoadSheet } from '@/features/operations/LoadSheet';
import { StopsSection } from '@/features/operations/StopsSection';
import { actionLabelKey, TripActionSheet, type TripAction } from '@/features/operations/TripActionSheet';
import { RouteTimeline } from '@/features/operations/RouteTimeline';
import { isRoundTrip, tripPlaces, tripRoute, tripStatusLabelKey, tripStatusTone } from '@/features/operations/tripPresentation';
import {
  canManageTrips,
  canReadCommercial,
  canReadProfit,
  compensationQuoteBody,
  MILEAGE_METHODS,
  mutationRefusedOffline,
  orderedLoads,
  textOf,
  tripActionsForRole,
  tripEditable,
  type MileageMethod,
} from '@/features/operations/contract';
import { loadTrip, readClassified } from '@/features/operations/operationsApi';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { TripEntries } from '@/features/operations/TripEntries';
import { useUnsavedGuard } from '@/navigation/useUnsavedGuard';
import { useSendOnce } from '@/features/shared/useSendOnce';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useTheme } from '@/theme/ThemeProvider';
import { useRefreshColors } from '@/theme/useRefreshColors';
import { space } from '@/theme/tokens';
import { formatBusinessDate, formatInr } from '@/utils/money';

const methodKey: Record<MileageMethod, 'ops.tank' | 'ops.fullTank' | 'ops.purchased'> = {
  tank_balance: 'ops.tank',
  full_tank_to_full_tank: 'ops.fullTank',
  purchased_fuel_estimate: 'ops.purchased',
};

export function TripDetail({ id }: { id: number }) {
  const { t } = useTranslation();
  const refreshColors = useRefreshColors();
  const locale = usePreferenceStore((state) => state.locale);
  const router = useRouter();
  const { colors } = useTheme();
  const client = useQueryClient();
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const online = useConnectivityStore((state) => state.online);
  const commercial = canReadCommercial(permissions);
  const profit = canReadProfit(permissions);
  const manage = canManageTrips(permissions);
  const features = useFeatures();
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
    enabled: authenticated && profit && features.ready && features.has('reports'),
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
  const [advanceAmount, setAdvanceAmount] = useState('');
  const [advanceDate, setAdvanceDate] = useState('');
  const [advanceKind, setAdvanceKind] = useState('initial');
  // How the money was handed over is the user's choice; nothing is assumed.
  const [advanceMode, setAdvanceMode] = useState('');
  const [submitOperation, startNewOperation] = useOperationRequest();
  const [sheet, setSheet] = useState<TripAction | 'load' | 'advance' | null>(null);
  const [confirmingAdvance, setConfirmingAdvance] = useState(false);
  const [payAction, setPayAction] = useState<SheetAction | null>(null);
  const [editingLoad, setEditingLoad] = useState<Record<string, unknown> | null>(null);
  const [sheetDirty, setSheetDirty] = useState(false);
  const guard = useUnsavedGuard(sheetDirty);
  const sendOnce = useSendOnce();
  const [tab, setTab] = useState('overview');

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
      setSheet(null);
      showSuccess(t('ops.tripUpdated'));
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'trip', id) });
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'trips') });
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'trip-history', id) });
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'dashboard-operations') });
    },
  });

  const addAdvance = useMutation({
    mutationFn: async () => {
      return submitOperation({
        method: 'POST',
        path: `/trips/${id}/advances`,
        body: {
          amount: advanceAmount.trim(),
          advance_date: advanceDate.trim(),
          advance_kind: advanceKind,
          payment_mode: advanceMode,
          driver_id: textOf(record ?? {}, 'driver_id'),
        },
      });
    },
    onSuccess: async () => {
      startNewOperation();
      setAdvanceAmount('');
      setAdvanceMode('');
      setSheet(null);
      showSuccess(t('ops.advanceSaved'));
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'trip-advances', id) });
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'trip-settlement', id) });
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'trip-report', id) });
    },
  });

  const header = {
    // A long route is the heading of the card below, not of the header bar.
    title: record && tripPlaces(record).length > 0 && tripPlaces(record).length <= 2 ? tripRoute(record) : t('ops.tripDetails'),
    subtitle: record ? [textOf(record, 'trip_number') || `#${id}`, textOf(record, 'vehicle_registration_snapshot')].filter(Boolean).join(' · ') : undefined,
    fallback: '/(app)/trips' as const,
    icon: 'trip' as const,
  };
  if (trip.isLoading) {
    return <AppScreen header={header}><SkeletonLoader variant="detail" /></AppScreen>;
  }
  if (readClassified(trip.error)?.kind === 'forbidden') {
    return (
      <AppScreen header={header}>
        <PermissionDeniedState onBack={() => router.back()} />
      </AppScreen>
    );
  }
  if (!record || trip.isError) {
    return (
      <AppScreen header={header}>
        <ErrorState onRetry={() => { void trip.refetch(); }} />
      </AppScreen>
    );
  }

  const freight = textOf(record, 'freight_amount');
  const reportTotals = asRecord(report.data?.totals);
  // Finishing a trip never depends on the plan; adding to it or assigning it does.
  const trips = features.has('trips.manage');
  const lifecycle = (actions as TripAction[]).filter((item) => item !== 'assign' || trips);
  const mayDiesel = features.has('diesel.manage');
  const mayExpense = features.has('expenses.manage');
  // The next step of the lifecycle is the footer button; every other permitted action stays below.
  const primary = (['start', 'complete', 'verify', 'assign'] as const).find((item) => lifecycle.includes(item));
  const others = lifecycle.filter((item) => item !== primary);
  const editable = tripEditable(status);
  const statusLabelKey = tripStatusLabelKey(status);
  const route = tripRoute(record);
  const places = tripPlaces(record);
  const mayReadDiesel = role !== 'driver' || permissions.includes('diesel.manage.own');
  const addable = (status === 'in_progress' || status === 'completed') && (mayDiesel || mayExpense);
  // A driver has no advance or settlement figures, so that tab does not exist for them.
  const tabs = [
    { id: 'overview', label: t('tripTab.overview') },
    { id: 'loads', label: t('tripTab.loads') },
    { id: 'spend', label: t('tripTab.spend') },
    ...(role === 'driver' ? [] : [{ id: 'advances', label: t('tripTab.advances') }]),
    { id: 'history', label: t('tripTab.history') },
  ];

  const close = () => {
    setSheet(null);
    setNotice('');
    setSheetDirty(false);
    setEditingLoad(null);
    act.reset();
    addAdvance.reset();
  };
  const open = (next: TripAction | 'load' | 'advance') => {
    setNotice('');
    setSheet(next);
  };
  const failureText = (error: unknown): string | null => {
    const classified = readClassified(error);
    return classified && !shouldEndSession(classified) ? classified.message : null;
  };
  const confirmAction = (action: TripAction) => {
    if (mutationRefusedOffline(online)) {
      setNotice(t('ops.offline'));
      return;
    }
    if (action === 'assign' && (vehicleId === '' || driverId === '')) {
      setNotice(t('validation.required'));
      return;
    }
    setNotice('');
    sendOnce((done) => act.mutate(action, { onSettled: done }));
  };
  const action = sheet && sheet !== 'load' && sheet !== 'advance' && lifecycle.includes(sheet) ? sheet : null;
  const toOptions = (rows: { id: number; label: string }[] | undefined) => (rows ?? []).map((item) => ({ id: String(item.id), label: item.label }));
  const advanceKindLabel = t(advanceKind === 'additional' ? 'ops.additional' : 'ops.initial');

  return (
    <AppScreen
      scroll
      header={header}
      footer={primary || addable ? (
        <>
          {addable ? (
            <View style={{ flexDirection: 'row', gap: space.sm }}>
              {mayDiesel ? <AppButton label={t('ops.addDiesel')} icon="diesel" variant="secondary" style={{ flex: 1 }} onPress={() => router.push(`/(app)/diesel/new?trip=${id}`)} /> : null}
              {mayExpense ? <AppButton label={t('ops.addExpense')} icon="expense" variant="secondary" style={{ flex: 1 }} onPress={() => router.push(`/(app)/expenses/new?trip=${id}`)} /> : null}
            </View>
          ) : null}
          {primary ? <AppButton label={t(actionLabelKey[primary])} trailing="›" onPress={() => open(primary)} /> : null}
        </>
      ) : undefined}
      refreshControl={<RefreshControl {...refreshColors} refreshing={trip.isRefetching} onRefresh={() => { void trip.refetch(); void history.refetch(); if (commercial) { void advances.refetch(); void settlement.refetch(); } if (profit && features.has('reports')) { void report.refetch(); } }} />}
    >
      <FilterBar value={tab} onChange={setTab} options={tabs} />
      {status === 'completed' && role !== 'driver' ? <InfoNote text={t('tripTab.reviewNote')} /> : null}
      {notice && sheet === null ? <AppText style={{ color: colors.error }}>{notice}</AppText> : null}
      {tab === 'overview' ? (
        <>
      <AppCard variant="premium" style={{ gap: space.md }}>
        <AppText variant="heading" weight="semibold">{route || t('ops.noRoute')}</AppText>
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: space.sm }}>
          <StatusBadge label={statusLabelKey ? t(statusLabelKey) : status} tone={tripStatusTone(status)} />
          {isRoundTrip(places) ? <StatusBadge label={t('ops.roundTrip')} tone="neutral" /> : null}
          <AppText variant="caption" muted style={{ flexShrink: 1 }}>{textOf(record, 'trip_number') || `#${id}`}</AppText>
        </View>
        {places.length >= 3 ? <RouteTimeline places={places} /> : null}
        <FactRows
          facts={[
            { label: t('ops.vehicle'), value: textOf(record, 'vehicle_registration_snapshot') },
            { label: t('ops.driver'), value: role !== 'driver' ? textOf(record, 'driver_name_snapshot') : '' },
            { label: t('ops.party'), value: role !== 'driver' ? textOf(record, 'party_name_snapshot') : '' },
            { label: t('ops.startDate'), value: dateText(textOf(record, 'planned_start_date'), locale) },
            { label: t('ops.endDate'), value: dateText(textOf(record, 'planned_end_date'), locale) },
            { label: t('ops.freight'), value: freight && role !== 'driver' ? formatInr(freight) : '' },
            { label: t('ops.odometerStart'), value: textOf(record, 'odometer_start') },
            { label: t('ops.odometerEnd'), value: textOf(record, 'odometer_end') },
          ]}
        />
        {manage && editable && trips ? (
          <AppButton label={t('ops.editTrip')} variant="secondary" onPress={() => router.push(`/(app)/trips/${id}/edit`)} />
        ) : null}
      </AppCard>

      {others.length > 0 ? (
        <>
          <SectionHeader title={t('ops.actions')} />
          {others.map((item) => (
            <AppButton key={item} label={t(actionLabelKey[item])} variant={item === 'cancel' ? 'dangerSoft' : 'secondary'} onPress={() => open(item)} />
          ))}
        </>
      ) : null}

      {role === 'driver' ? null : (
        <>
          <SectionHeader title={t('ops.report')} />
          <AppCard style={{ gap: space.md }}>
            {!profit ? <AppText muted>{t('ops.reportHidden')}</AppText> : !features.has('reports') ? <AppText muted>{t('dash.notInPlan')}</AppText> : reportTotals ? (
              <>
                <AppText variant="caption" muted>{t('ops.countedOnce')}</AppText>
                <FactRows facts={Object.entries(reportTotals).map(([key, value]) => reportFact(key, value, t))} />
              </>
            ) : <AppText muted>{t('ops.emptyBody')}</AppText>}
          </AppCard>
        </>
      )}

        </>
      ) : null}
      {tab === 'loads' ? (
        <>
      <SectionHeader title={t('ops.loads')}  />
      {loads.length === 0 ? <AppText muted>{t('ops.noLoads')}</AppText> : (
        <ListGroup>
          {loads.map((load) => {
            const amount = textOf(load, 'freight_amount');
            return (
              <ListItem
                key={String(load.id)}
                icon="route"
                title={`${textOf(load, 'sequence')}. ${textOf(load, 'origin_name_snapshot')} → ${textOf(load, 'destination_name_snapshot')}`}
                subtitle={textOf(load, 'is_empty_travel') === 'true'
                  ? t('ops.emptyTravel')
                  : [textOf(load, 'party_name_snapshot'), textOf(load, 'material_name_snapshot')].filter(Boolean).join(' · ') || undefined}
                onPress={editable && (manage || role === 'driver') ? () => { setEditingLoad(load); open('load'); } : undefined}
                right={amount && role !== 'driver' ? <AppText weight="semibold" tabular>{formatInr(amount)}</AppText> : undefined}
              />
            );
          })}
        </ListGroup>
      )}
      {trips && editable && (manage || role === 'driver') ? <AppButton label={t('ops.addLoad')} variant="secondary" onPress={() => { setEditingLoad(null); open('load'); }} /> : null}

      <StopsSection tripId={id} loads={loads} options={options.data} canWrite={manage && editable && trips} onDirty={setSheetDirty} />
      {role === 'driver' ? <AppButton label={t('stops.title')} icon="route" variant="secondary" onPress={() => router.push(`/(app)/trips/${id}/stops`)} /> : null}

        </>
      ) : null}
      {tab === 'spend' ? (
        <>
      <SectionHeader title={t('ops.expensesTitle')} />
      <AppCard><ExpenseTotals tripId={id} /></AppCard>
      <TripEntries tripId={id} diesel={mayReadDiesel} expenses />
      {trips && mayDiesel && mayExpense ? null : <InfoNote text={t('subscription.featureOff')} />}
        </>
      ) : null}
      {tab === 'advances' ? (
        <>
      {/* A driver has no advance or profit figures, so those sections are left out for them. */}
      {role === 'driver' ? null : (
        <>
          <SectionHeader title={t('ops.advances')} />
          <AppCard style={{ gap: space.md }}>
            {!commercial ? <AppText muted>{t('ops.driverAdvanceHidden')}</AppText> : (
              <>
                <AppText variant="caption" muted>{t('ops.notExpense')}</AppText>
                {(advances.data ?? []).map((row) => (
                  <FactRows
                    key={String(row.id)}
                    facts={[{
                      label: [t(textOf(row, 'advance_kind') === 'additional' ? 'ops.additional' : 'ops.initial'), valueLabel(t, textOf(row, 'payment_mode')), dateText(textOf(row, 'advance_date').slice(0, 10), locale)].filter(Boolean).join(' · '),
                      value: formatInr(textOf(row, 'amount')),
                    }]}
                  />
                ))}
                {advances.data && advances.data.length > 0 ? (
                  <>
                    <AppText variant="label">{t('ops.byMode')}</AppText>
                    <FactRows facts={advanceTotalsByMode(advances.data).map((item) => ({ label: valueLabel(t, item.mode), value: formatInr(item.amount) }))} />
                  </>
                ) : null}
                {settlement.data ? (
                  <FactRows
                    facts={[
                      { label: t('ops.advanceTotal'), value: formatInr(textOf(settlement.data, 'total_advance_amount')) },
                      { label: t('expenseState.approvedTotal'), value: formatInr(textOf(settlement.data, 'total_actual_expense_amount')) },
                      { label: t('expenseState.pendingTotal'), value: formatInr(textOf(settlement.data, 'pending_expense_amount')) },
                      { label: t('ops.reimbursable'), value: formatInr(textOf(settlement.data, 'reimbursement_payable_amount')) },
                      { label: t('ops.recoverable'), value: formatInr(textOf(settlement.data, 'outstanding_amount')) },
                    ]}
                  />
                ) : null}
                {advances.isError || settlement.isError ? <ErrorState onRetry={() => { void advances.refetch(); void settlement.refetch(); }} /> : null}
                <AppButton label={t('accounts.settlement')} variant="secondary" onPress={() => router.push(`/(app)/accounts/settlement?trip=${id}`)} />
                {manage && trips ? <AppButton label={t('ops.recordAdvance')} variant="secondary" onPress={() => open('advance')} /> : null}
              </>
            )}
          </AppCard>
        </>
      )}

      <SectionHeader title={t('ops.quote')} subtitle={quote ? t(textOf(quote, 'additive_to_monthly_salary') === 'true' ? 'ops.allowanceNote' : 'ops.wageNote') : undefined} />
      <AppCard style={{ gap: space.md }}>
        <DateField label={t('ops.departure')} value={departure} onChange={setDeparture} />
        <DateField label={t('ops.returnDate')} value={returnDate} onChange={setReturnDate} />
        <AppButton label={t('ops.quote')} variant="secondary" onPress={() => {
          const quoteBody = compensationQuoteBody({ driverId: textOf(record, 'driver_id'), departure, returnDate });
          if (mutationRefusedOffline(online)) {
            setNotice(t('ops.offline'));
            return;
          }
          if (!quoteBody) {
            setNotice(t('validation.required'));
            return;
          }
          setNotice('');
          void api.request<Record<string, unknown>>({ method: 'POST', path: '/driver-compensation/quote', body: quoteBody }).then((response) => {
            setQuote(asRecord(response.data.compensation_quote));
          }).catch((error: unknown) => {
            const message = failureText(error);
            if (message) {
              setNotice(message);
            }
          });
        }} />
        {notice && sheet === null ? <AppText style={{ color: colors.error }}>{notice}</AppText> : null}
        {role !== 'driver' && (manage || permissions.includes('driver_compensation.manage')) ? (
          <AppButton label={t('pay.record')} variant="secondary" onPress={() => setPayAction({
            title: t('pay.record'), path: `/trips/${id}/compensation-entries`, note: t('pay.oncePerTrip'),
            fields: [
              { key: 'departure_date', label: t('ops.departure'), type: 'date', initial: departure || textOf(record, 'planned_start_date').slice(0, 10) },
              { key: 'return_date', label: t('ops.returnDate'), type: 'date', initial: returnDate },
            ],
          })} />
        ) : null}
        {quote ? (
          <FactRows
            facts={[
              { label: t('ops.days'), value: textOf(quote, 'days') },
              { label: t('ops.rate'), value: formatInr(textOf(quote, 'rate')) },
              { label: t('ops.amount'), value: formatInr(textOf(quote, 'amount')) },
            ]}
          />
        ) : null}
      </AppCard>

        </>
      ) : null}
      {tab === 'history' ? (
        <>
      <SectionHeader title={t('ops.history')} />
      <AppCard style={{ gap: space.sm }}>
        {(history.data ?? []).length === 0 ? <AppText muted>{t('ops.noHistory')}</AppText> : history.data?.map((row) => (
          <AppText key={String(row.id)}>{statusText(textOf(row, 'from_status'))} → {statusText(textOf(row, 'to_status'))}</AppText>
        ))}
      </AppCard>

      <SectionHeader title={t('ops.mileage')} subtitle={t('ops.mileageNote')} />
      <AppCard style={{ gap: space.md }}>
        <AppButton label={t('fuel.readingsTitle')} onPress={() => router.push(`/(app)/trips/${id}/fuel`)} />
        {MILEAGE_METHODS.map((method) => (
          <View key={method} style={{ gap: space.sm }}>
            <AppButton
              label={t(methodKey[method])}
              variant="secondary"
              onPress={() => {
                void api.request<Record<string, unknown>>({ method: 'GET', path: `/trips/${id}/fuel-mileage/preview?method=${method}` }).then((response) => {
                  const preview = asRecord(response.data.mileage_preview);
                  if (preview) {
                    setMileage((current) => ({ ...current, [method]: preview }));
                  }
                }).catch((error: unknown) => {
                  const message = failureText(error);
                  if (message) {
                    setNotice(message);
                  }
                });
              }}
            />
            {mileage[method] ? <MileageFacts record={mileage[method]} method={method} /> : null}
          </View>
        ))}
      </AppCard>

        </>
      ) : null}

      {tab === 'history' ? <HistoryLink subject="trip" id={id} /> : null}
      <TripActionSheet
        action={action}
        tripNumber={header.title}
        odometer={odometer}
        onOdometer={setOdometer}
        reason={reason}
        onReason={setReason}
        showReason={lifecycle.includes('cancel') || lifecycle.includes('verify')}
        vehicleId={vehicleId}
        onVehicle={setVehicleId}
        driverId={driverId}
        onDriver={setDriverId}
        vehicles={toOptions(options.data?.vehicles)}
        drivers={toOptions(options.data?.drivers)}
        facts={[
          { label: t('ops.vehicle'), value: textOf(record, 'vehicle_registration_snapshot') },
          { label: t('driver.route'), value: route },
          { label: t('ops.loads'), value: String(loads.length) },
        ]}
        pending={act.isPending}
        error={notice || failureText(act.error)}
        onConfirm={() => { if (action) confirmAction(action); }}
        onClose={close}
      />

      {sheet === 'load' && editable ? (
        <LoadSheet
          tripId={id}
          load={editingLoad}
          number={editingLoad ? undefined : loads.length + 1}
          canDelete={manage && loads.length > 1}
          driver={role === 'driver'}
          options={options.data}
          onDirty={setSheetDirty}
          onClose={close}
          onSaved={async () => {
            close();
            await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'trip', id) });
            await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'trip-report', id) });
            await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'trips') });
          }}
        />
      ) : null}
      {guard.dialog}
      <ActionSheet action={payAction} onClose={() => setPayAction(null)} onDone={() => client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'driver-pay') })} />

      <RequiredCheck notice={notice}>
      <BottomSheet
        visible={sheet === 'advance' && manage && commercial}
        title={t('ops.recordAdvance')}
        onClose={close}
        footer={
          <>
            {notice || failureText(addAdvance.error) ? <AppText style={{ color: colors.error }}>{notice || failureText(addAdvance.error)}</AppText> : null}
            <AppButton label={t('ops.saveAdvance')} loading={addAdvance.isPending} onPress={() => {
              if (mutationRefusedOffline(online)) {
                setNotice(t('ops.offline'));
                return;
              }
              if (advanceAmount.trim() === '' || advanceDate.trim() === '' || advanceMode === '') {
                setNotice(t('validation.required'));
                return;
              }
              setNotice('');
              setConfirmingAdvance(true);
            }} />
          </>
        }
      >
        <FilterBar value={advanceKind} onChange={setAdvanceKind} options={[{ id: 'initial', label: t('ops.initial') }, { id: 'additional', label: t('ops.additional') }]} />
        <AppInput required label={t('ops.advanceAmount')} value={advanceAmount} onChangeText={setAdvanceAmount} keyboardType="decimal-pad" />
        <DateField required label={t('ops.advanceDate')} value={advanceDate} onChange={setAdvanceDate} />
        <FieldLabel required label={t('ops.paymentMode')} />
        <FilterBar value={advanceMode} onChange={setAdvanceMode} options={['cash', 'online', 'other'].map((id) => ({ id, label: valueLabel(t, id) }))} />
        <ConfirmationDialog
          visible={confirmingAdvance}
          title={t('ops.advanceConfirmTitle')}
          body={t('ops.notExpense')}
          rows={[
            { label: t('ops.advanceType'), value: advanceKindLabel },
            { label: t('ops.amount'), value: `₹${advanceAmount.trim()}` },
            { label: t('ops.advanceDate'), value: dateText(advanceDate, locale) },
            { label: t('ops.paymentMode'), value: valueLabel(t, advanceMode) },
            {
              label: t('ops.driver'),
              value: textOf(record, 'driver_name_snapshot')
                || toOptions(options.data?.drivers).find((item) => item.id === textOf(record, 'driver_id'))?.label
                || '—',
            },
          ]}
          confirmLabel={t('ops.saveAdvance')}
          onCancel={() => setConfirmingAdvance(false)}
          onConfirm={() => {
            setConfirmingAdvance(false);
            if (!addAdvance.isPending) {
              addAdvance.mutate();
            }
          }}
        />
      </BottomSheet>
      </RequiredCheck>
    </AppScreen>
  );

  function statusText(value: string): string {
    const key = tripStatusLabelKey(value);
    return key ? t(key) : value || '—';
  }
}

function dateText(value: string, locale: 'en' | 'hi' | 'gu'): string {
  return value ? formatBusinessDate(value, locale) : '';
}

const reportKeys = {
  freight_entry_count: 'ops.reportFreightEntries',
  known_freight_subtotal: 'ops.reportKnownFreight',
  total_freight_amount: 'ops.reportTotalFreight',
  missing_freight_count: 'ops.reportMissingFreight',
  actual_expense_amount: 'ops.reportActualExpense',
  diesel_amount: 'ops.reportDiesel',
  total_expense_amount: 'ops.reportTotalExpense',
  driver_advance_amount: 'ops.reportAdvance',
  contribution_amount: 'ops.reportContribution',
  profitability_complete: 'ops.reportComplete',
  advance_excluded_from_contribution: 'ops.reportAdvanceExcluded',
  shared_expenses_counted_once: 'ops.reportSharedOnce',
} as const;

/** A known total gets its own words. An unknown one keeps the server's key, so nothing is hidden. */
function reportFact(key: string, value: unknown, t: TFunction): { label: string; value: string } {
  const known = Object.prototype.hasOwnProperty.call(reportKeys, key) ? reportKeys[key as keyof typeof reportKeys] : null;
  const text = value === true
    ? t('ops.yes')
    : value === false
      ? t('ops.no')
      : value === null || value === undefined
        ? '—'
        : key.endsWith('_amount') || key.endsWith('_subtotal')
          ? formatInr(String(value))
          : String(value);
  return { label: known ? t(known) : key.replaceAll('_', ' '), value: text };
}

function MileageFacts({ record, method }: { record: Record<string, unknown>; method: MileageMethod }) {
  const { t } = useTranslation();
  const estimated = record.is_estimated === true;
  const status = textOf(record, 'calculation_status');
  return (
    <View style={{ gap: space.xs }}>
      <AppText weight="semibold">{estimated ? t('ops.estimated') : t('ops.actual')} · {t(methodKey[method])}</AppText>
      {status ? <AppText variant="caption" muted>{valueLabel(t, status)}</AppText> : null}
      {textOf(record, 'km_per_litre') ? <AppText tabular>{textOf(record, 'km_per_litre')} km/L</AppText> : <AppText muted>{t('ops.missing')}</AppText>}
      {textOf(record, 'message') ? <AppText variant="caption" muted>{textOf(record, 'message')}</AppText> : null}
    </View>
  );
}
