import { useCallback, useState } from 'react';
import { RefreshControl, View } from 'react-native';
import { type Href, useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { useFeatures } from '@/features/subscription/useFeatures';
import type { ClassifiedError } from '@/api/errors';
import { HistoryLink } from '@/features/activity/HistoryLink';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { ConfirmationDialog } from '@/components/ConfirmationDialog';
import { ErrorState } from '@/components/ErrorState';
import { FactRows } from '@/components/FactRows';
import { FinancialSummaryCard } from '@/components/FinancialSummaryCard';
import { InfoNote } from '@/components/InfoNote';
import { ListGroup, ListItem } from '@/components/ListItem';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SectionHeader } from '@/components/SectionHeader';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { StatisticCard } from '@/components/StatisticCard';
import { StatusBadge } from '@/components/StatusBadge';
import { showSuccess } from '@/components/Toast';
import type { MasterDefinition } from '@/features/masters/catalog';
import { asRecord, canManageMasters, masterMutationBlocked, roleMayOpenMaster } from '@/features/masters/contract';
import { archiveMaster, loadDropdowns, loadMasterRecord, restoreMaster } from '@/features/masters/masterApi';
import { AssignmentPanel, CompensationRatesPanel, DocumentsPanel, GroupMembersPanel, PartnershipPanel, PumpRatesPanel } from '@/features/masters/MasterPanels';
import { recordFacts } from '@/features/masters/presentation';
import { statusTone, valueLabel } from '@/features/shared/labels';
import { useSendOnce } from '@/features/shared/useSendOnce';
import { useUnsavedGuard } from '@/navigation/useUnsavedGuard';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { useTheme } from '@/theme/ThemeProvider';
import { useRefreshColors } from '@/theme/useRefreshColors';
import { layout, space } from '@/theme/tokens';
import { formatInr } from '@/utils/money';
import { AppLoginCard } from '@/features/team/AppLogin';
import { OwnerAccessCard, ownerAccessOf } from '@/features/team/OwnerAccess';

type Section = 'assignment' | 'documents' | 'partnership' | 'rates' | 'pump-rates' | 'members';

export function MasterDetail({ definition, id, editHref }: { definition: MasterDefinition; id: number; editHref: string }) {
  const { t } = useTranslation();
  const refreshColors = useRefreshColors();
  const router = useRouter();
  const { colors } = useTheme();
  const locale = usePreferenceStore((state) => state.locale);
  const client = useQueryClient();
  const { userId, companyId, role, permissions, authenticated } = useTenantScope();
  const online = useConnectivityStore((state) => state.online);
  const manage = authenticated && canManageMasters(role, permissions);
  const features = useFeatures();
  const allowed = authenticated && roleMayOpenMaster(role, definition.kind);
  const [confirm, setConfirm] = useState<'archive' | 'restore' | null>(null);
  const [notice, setNotice] = useState('');
  const [section, setSection] = useState<Section | null>(null);
  // Which section sheets hold typed input that leaving the screen would lose.
  const [drafts, setDrafts] = useState<Partial<Record<Section, boolean>>>({});
  const report = useCallback((key: Section, dirty: boolean) => {
    setDrafts((current) => (Boolean(current[key]) === dirty ? current : { ...current, [key]: dirty }));
  }, []);
  const guard = useUnsavedGuard(Object.values(drafts).some(Boolean));
  const sendOnce = useSendOnce();

  const record = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'master', definition.kind, id),
    enabled: allowed,
    queryFn: ({ signal }) => loadMasterRecord(definition, id, role, signal),
    retry: false,
  });
  const options = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'masters-dropdowns'),
    enabled: allowed && role !== 'driver' && definition.fields.some((field) => field.optionsFrom),
    queryFn: ({ signal }) => loadDropdowns(signal),
    retry: false,
  });

  const archive = useMutation({
    mutationFn: () => archiveMaster(definition, id),
    onSuccess: async () => {
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'masters', definition.kind) });
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'masters-dropdowns') });
      showSuccess(t('common.saved'));
      guard.leave(() => router.back());
    },
  });
  const restore = useMutation({
    mutationFn: () => restoreMaster(definition, id),
    onSuccess: async () => {
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'master', definition.kind, id) });
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'masters', definition.kind) });
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'masters-dropdowns') });
      showSuccess(t('common.saved'));
    },
  });

  const shell = { title: t(definition.titleKey), fallback: '/(app)/home' as const, icon: definition.icon };
  const denied = (
    <AppScreen header={shell}>
      <PermissionDeniedState onBack={() => router.back()} />
    </AppScreen>
  );
  if (!roleMayOpenMaster(role, definition.kind)) {
    return denied;
  }
  if (record.isLoading) {
    return <AppScreen header={shell}><SkeletonLoader variant="detail" /></AppScreen>;
  }
  if (record.isError || !record.data) {
    const error = record.error as ClassifiedError | null;
    if (error?.kind === 'forbidden') {
      return denied;
    }
    return <AppScreen header={shell}><ErrorState onRetry={() => void record.refetch()} /></AppScreen>;
  }

  const row = record.data;
  const vehicle = definition.kind === 'vehicles';
  const driver = definition.kind === 'drivers';
  const title = definition.title(row) || t(definition.titleKey);
  const rawSubtitle = definition.subtitle(row);
  const subtitle = definition.kind === 'partners' || definition.kind === 'expense-categories' ? valueLabel(t, rawSubtitle) : rawSubtitle;
  const statusValue = row[definition.statusField];
  const status = typeof statusValue === 'string' ? statusValue : '';
  const archived = status === 'archived';
  const badge = status ? <StatusBadge label={valueLabel(t, status)} tone={statusTone(status)} /> : undefined;
  const facts = recordFacts(definition, row, { role, locale, t, options: options.data });
  const access = ownerAccessOf(row);
  const open = (next: Section) => () => setSection(next);
  const close = () => setSection(null);
  const failure = (archive.error ?? restore.error) as ClassifiedError | null;
  const act = () => {
    const chosen = confirm;
    setConfirm(null);
    if (!chosen) {
      return;
    }
    if (masterMutationBlocked(online)) {
      setNotice(t('masters.offline'));
      return;
    }
    setNotice('');
    sendOnce((done) => (chosen === 'restore' ? restore : archive).mutate(undefined, { onSettled: done }));
  };

  return (
    <AppScreen
      scroll
      header={{ title, subtitle: subtitle || undefined, fallback: '/(app)/home', icon: definition.icon }}
      footer={manage && !archived && features.allows(String(editHref)) ? <AppButton label={t(vehicle ? 'masters.editVehicle' : 'masters.edit')} trailing="›" onPress={() => router.push(editHref as Href)} /> : undefined}
      refreshControl={<RefreshControl {...refreshColors} refreshing={record.isRefetching} onRefresh={() => { void record.refetch(); }} />}
    >
      {vehicle && role !== 'driver' ? <AppButton label={t('odometer.title')} variant="secondary" onPress={() => router.push(`/(app)/vehicles/${id}/odometer`)} /> : null}
      {vehicle ? (
        <VehicleSummary row={row} status={status} />
      ) : (
        <ListGroup>
          <ListItem icon={definition.icon} title={title} subtitle={subtitle || undefined} right={badge} />
        </ListGroup>
      )}
      {facts.length > 0 ? <AppCard variant="premium"><FactRows facts={facts} /></AppCard> : null}
      {definition.kind === 'partners' && access && !archived ? (
        <OwnerAccessCard partnerId={id} access={access} onChanged={() => record.refetch()} />
      ) : null}
      {driver && manage && role !== 'driver' && !archived ? (
        <AppLoginCard path={`/drivers/${id}/pin`} state={String(row.login_state ?? (row.has_pin ? 'pin' : 'none'))} mobile={String(row.login_mobile ?? row.mobile ?? '')} onChanged={() => record.refetch()} />
      ) : null}

      {definition.kind === 'vehicle-groups' && !archived ? (
        <ListGroup>
          <ListItem icon="vehicles" title={t('masters.groupVehicles')} onPress={open('members')} />
        </ListGroup>
      ) : null}

      {!archived && (vehicle || driver || (definition.kind === 'fuel-pumps' && role !== 'driver')) ? (
        <>
          <SectionHeader title={t(vehicle ? 'masters.management' : 'masters.records')} />
          <ListGroup>
            {vehicle ? <ListItem icon="driver" title={t('masters.driverHistory')} subtitle={t('masters.history')} onPress={open('assignment')} /> : null}
            {driver ? <ListItem icon="wallet" title={t('masters.rates')} onPress={open('rates')} /> : null}
            {vehicle || driver ? <ListItem icon="document" title={t('masters.documents')} subtitle={t('masters.documentsHelp')} onPress={open('documents')} /> : null}
            {vehicle && role !== 'driver' ? <ListItem icon="partner" title={t('masters.partnershipRow')} onPress={open('partnership')} /> : null}
            {definition.kind === 'fuel-pumps' ? <ListItem icon="fuel-pump" title={t('masters.rateHistory')} onPress={open('pump-rates')} /> : null}
          </ListGroup>
          {vehicle && role !== 'driver' ? <InfoNote text={t('masters.fastagUnavailable')} /> : null}
        </>
      ) : null}

      {notice || failure ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{notice || (failure?.code === 'restore_conflict' ? t('masters.restoreConflict') : failure?.message)}</AppText> : null}
      {definition.kind === 'parties' && (permissions.includes('accounting.read') || permissions.includes('ledger.party.manage')) ? (
        <AppButton label={t('accounts.partyLedger')} variant="secondary" onPress={() => router.push(`/(app)/accounts/party?id=${id}` as Href)} />
      ) : null}
      {manage && (!archived || definition.hasRestore) ? (
        <View style={{ gap: layout.stackGap, marginTop: space.sm }}>
          {definition.hasRestore && archived ? (
            <AppButton label={t('masters.restore')} variant="secondary" loading={restore.isPending} onPress={() => setConfirm('restore')} />
          ) : null}
          {!archived ? (
            <AppButton label={t('masters.archive')} variant="dangerSoft" loading={archive.isPending} onPress={() => setConfirm('archive')} />
          ) : null}
        </View>
      ) : null}

      {vehicle ? (
        <>
          <AssignmentPanel vehicleId={id} manage={manage} visible={section === 'assignment'} onClose={close} onDraft={report} />
          <DocumentsPanel path={`/vehicles/${id}/documents`} manage={manage} kinds={['photo', 'insurance', 'fitness', 'permit', 'puc', 'rc', 'other']} visible={section === 'documents'} onClose={close} onDraft={report} />
          {role !== 'driver' ? <PartnershipPanel vehicleId={id} manage={manage} visible={section === 'partnership'} onClose={close} onDraft={report} /> : null}
        </>
      ) : null}
      {driver ? (
        <>
          {permissions.includes('accounting.read') ? <AppButton label={t('pay.title')} variant="secondary" onPress={() => router.push(`/(app)/drivers/${id}/pay`)} /> : null}
          <CompensationRatesPanel driverId={id} enabled={role !== 'driver' || asRecord(row)?.user_id !== undefined} visible={section === 'rates'} onClose={close} />
          <DocumentsPanel path={`/drivers/${id}/documents`} manage={manage && role !== 'driver'} kinds={['photo', 'licence', 'aadhaar', 'other']} visible={section === 'documents'} onClose={close} onDraft={report} />
        </>
      ) : null}
      {definition.kind === 'fuel-pumps' && role !== 'driver' ? <PumpRatesPanel pumpId={id} manage={manage} visible={section === 'pump-rates'} onClose={close} onDraft={report} /> : null}

      {definition.kind === 'vehicles' || definition.kind === 'drivers' || definition.kind === 'parties' || definition.kind === 'fuel-pumps' ? (
        <HistoryLink subject={definition.kind === 'vehicles' ? 'vehicle' : definition.kind === 'drivers' ? 'driver' : definition.kind === 'parties' ? 'party' : 'fuel_pump'} id={id} />
      ) : null}

      {definition.kind === 'vehicle-groups' ? <GroupMembersPanel groupId={id} manage={manage} visible={section === 'members'} onClose={close} onDraft={report} /> : null}

      <ConfirmationDialog
        visible={confirm !== null}
        title={t(confirm === 'restore' ? 'masters.restore' : 'masters.archive')}
        body={t(confirm === 'restore' ? 'masters.confirmRestore' : 'masters.confirmArchive')}
        rows={[{ label: t(definition.titleKey), value: title }]}
        confirmLabel={t(confirm === 'restore' ? 'masters.restore' : 'masters.archive')}
        onCancel={() => setConfirm(null)}
        onConfirm={act}
        tone={confirm === 'restore' ? 'primary' : 'danger'}
      />
      {guard.dialog}
    </AppScreen>
  );
}

function VehicleSummary({ row, status }: { row: Record<string, unknown>; status: string }) {
  const { t } = useTranslation();
  const reading = typeof row.current_odometer === 'string' ? row.current_odometer : null;
  const driverName = asRecord(row.assigned_driver)?.name;
  return (
    <View style={{ gap: layout.stackGap }}>
      <FinancialSummaryCard
        artwork={false}
        label={t('masters.odometer')}
        value={reading ? `${formatInr(reading).replace('₹', '')} ${t('masters.km')}` : t('dashboard.unavailableValue')}
        note={reading ? (typeof driverName === 'string' ? driverName : undefined) : t('dashboard.figureUnavailable')}
      />
      <View style={{ flexDirection: 'row', gap: layout.stackGap }}>
        <StatisticCard label={t('masters.mileageUnavailable')} value={t('dashboard.unavailableValue')} />
        <StatisticCard label={t('masters.status')} value={status ? valueLabel(t, status) : t('dashboard.unavailableValue')} />
      </View>
    </View>
  );
}
