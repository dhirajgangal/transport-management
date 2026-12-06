import { useState } from 'react';
import { View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useInfiniteQuery, useQuery, useQueryClient } from '@tanstack/react-query';

import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppInput } from '@/components/AppInput';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { ChoiceChips } from '@/features/operations/ChoiceChips';
import { DateField } from '@/components/DateField';
import { ErrorState } from '@/components/ErrorState';
import { FactRows } from '@/components/FactRows';
import { InfoNote } from '@/components/InfoNote';
import { ListGroup, ListItem } from '@/components/ListItem';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SelectInput } from '@/components/SelectInput';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { StatusBadge } from '@/components/StatusBadge';
import { loadObject, loadRows, recordOf } from '@/features/accounting/accountingApi';
import { canManageAccounting, canManagePartyLedger, canManagePumpLedger, canReadAccounting, hasPermission } from '@/features/accounting/contract';
import { loadDropdowns } from '@/features/masters/masterApi';
import { readableDate } from '@/features/masters/presentation';
import { textOf } from '@/features/operations/contract';
import { readClassified } from '@/features/operations/operationsApi';
import { ActionSheet, type SheetAction } from '@/features/shared/ActionSheet';
import { statusTone, valueLabel } from '@/features/shared/labels';
import { useSavedSubmission } from '@/features/shared/savedSubmission';
import { SubmissionPanel } from '@/features/shared/SubmissionPanel';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { space } from '@/theme/tokens';
import { formatInr } from '@/utils/money';

type Row = Record<string, unknown>;
export type DocumentSide = 'receipt' | 'payment';

const SIDES = {
  receipt: { path: '/accounting/party-receipts', list: 'party_receipts', one: 'party_receipt', name: 'party_name', owner: 'party_id', date: 'receipt_date', targets: (id: string) => `/accounting/parties/${id}/receivables`, targetKey: 'receivables', targetField: 'receivable_id' },
  payment: { path: '/accounting/pump-payments', list: 'pump_payments', one: 'pump_payment', name: 'fuel_pump_name', owner: 'fuel_pump_id', date: 'payment_date', targets: (id: string) => `/accounting/fuel-pumps/${id}/payables`, targetKey: 'payables', targetField: 'payable_id' },
} as const;

const rowsOf = (value: unknown): Row[] => (Array.isArray(value) ? (value as Row[]) : []);
const money = (value: string) => (value ? formatInr(value) : '');
const positive = (value: string) => /[1-9]/.test(value) && !value.startsWith('-');
const today = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata' }).format(new Date());

function useLedger() {
  const client = useQueryClient();
  const { userId, companyId, permissions, authenticated } = useTenantScope();
  const locale = usePreferenceStore((state) => state.locale);
  return {
    permissions,
    read: authenticated && (canReadAccounting(permissions) || hasPermission(permissions, 'ledger.party.manage', 'ledger.pump.manage')),
    authenticated,
    key: (...parts: (string | number)[]) => tenantKey({ userId, companyId }, ...(parts as [string])),
    day: (value: string) => (value ? readableDate(value.slice(0, 10), locale) : ''),
    refresh: async () => {
      for (const name of ['ledger-doc', 'ledger', 'accounting-list', 'accounting-receivables', 'accounting-payables', 'accounting-unallocated', 'statement', 'records']) {
        await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, name) });
      }
    },
  };
}

function Denied({ title }: { title: string }) {
  const router = useRouter();
  return <AppScreen header={{ title, fallback: '/(app)/accounts', icon: 'reports' }}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
}

/** Outstanding receivables or payables with their ageing buckets. */
export function OutstandingScreen({ side }: { side: 'receivable' | 'payable' }) {
  const { t } = useTranslation();
  const router = useRouter();
  const l = useLedger();
  const [asOf, setAsOf] = useState(today());
  const [search, setSearch] = useState('');
  const [shown, setShown] = useState(50);
  const report = useQuery({
    queryKey: l.key('ledger-doc', 'ageing', side, asOf), enabled: l.read, retry: false,
    queryFn: async ({ signal }) => recordOf((await loadObject(`/accounting/reports/${side}-ageing?as_of=${asOf || today()}`, signal))[`${side}s_report`]),
  });
  const title = t(side === 'receivable' ? 'ledger.receivables' : 'ledger.payables');
  if (!l.read) return <Denied title={title} />;
  const items = rowsOf(report.data?.items);
  const nameKey = side === 'receivable' ? 'party_name' : 'fuel_pump_name';
  const needle = search.trim().toLowerCase();
  const matching = needle ? items.filter((row) => textOf(row, nameKey).toLowerCase().includes(needle)) : items;
  // Sums are shown from the server's decimal strings, added in paise so no rounding appears.
  const paise = (value: string) => Math.round(Number(value) * 100);
  const buckets = ['current', '1_30', '31_60', '61_plus', 'missing_due_date']
    .map((bucket) => ({ bucket, rows: items.filter((row) => textOf(row, 'ageing_bucket') === bucket) }))
    .filter((group) => group.rows.length > 0);
  return (
    <AppScreen art="partyLedger" scroll header={{ title, fallback: '/(app)/accounts', icon: side === 'receivable' ? 'party-ledger' : 'pump-ledger' }}>
      <AppCard style={{ gap: space.md }}>
        <DateField label={t('ledger.asOf')} value={asOf} onChange={setAsOf} />
        <AppInput label={t('ledger.search')} value={search} onChangeText={setSearch} />
      </AppCard>
      <InfoNote text={t(side === 'receivable' ? 'ledger.ageingNote' : 'ledger.payableAgeingNote')} />
      {report.isLoading ? <SkeletonLoader rows={3} /> : null}
      {report.isError ? <ErrorState onRetry={() => { void report.refetch(); }} /> : null}
      {report.data ? (
        <AppCard variant="premium">
          <FactRows facts={[
            { label: t('ledger.total'), value: money(textOf(report.data, 'total_outstanding')) },
            ...(side === 'receivable' ? [{ label: t('ledger.overdue'), value: money(textOf(report.data, 'overdue_total')) }] : []),
            ...buckets.map((group) => ({ label: t(`ledger.bucket.${group.bucket}`), value: money((group.rows.reduce((sum, row) => sum + paise(textOf(row, 'outstanding_amount')), 0) / 100).toFixed(2)) })),
          ]} />
        </AppCard>
      ) : null}
      {report.data && matching.length === 0 ? <AppText muted>{t('ledger.none')}</AppText> : null}
      {matching.length > 0 ? (
        <ListGroup>
          {matching.slice(0, shown).map((row) => (
            <ListItem
              key={textOf(row, `${side}_id`)}
              icon="document"
              title={textOf(row, nameKey) || `#${textOf(row, `${side}_id`)}`}
              subtitle={[l.day(textOf(row, 'accounting_date')), textOf(row, 'due_date') ? t('ledger.dueOn', { date: l.day(textOf(row, 'due_date')) }) : '', Number(row.days_overdue) > 0 ? t('ledger.daysLate', { count: Number(row.days_overdue) }) : t(`ledger.bucket.${textOf(row, 'ageing_bucket')}`)].filter(Boolean).join(' · ')}
              right={<AppText weight="semibold" tabular>{money(textOf(row, 'outstanding_amount'))}</AppText>}
              onPress={side === 'receivable' ? () => router.push(`/(app)/accounts/party?id=${String(row.party_id)}` as '/(app)/accounts') : undefined}
            />
          ))}
        </ListGroup>
      ) : null}
      {matching.length > shown ? <AppButton label={t('ledger.more')} variant="secondary" onPress={() => setShown((count) => count + 50)} /> : null}
    </AppScreen>
  );
}

/** Receipts or pump payments with money not yet allocated. */
export function UnallocatedScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const l = useLedger();
  const report = useQuery({
    queryKey: l.key('ledger-doc', 'unallocated'), enabled: l.read, retry: false,
    queryFn: async ({ signal }) => recordOf((await loadObject('/accounting/reports/unallocated', signal)).unallocated),
  });
  const title = t('ledger.unallocated');
  if (!l.read) return <Denied title={title} />;
  const groups = [
    { side: 'receipt' as const, rows: rowsOf(report.data?.party_receipts), title: t('accounts.receipts') },
    { side: 'payment' as const, rows: rowsOf(report.data?.pump_payments), title: t('accounts.pumpPayments') },
  ];
  return (
    <AppScreen scroll header={{ title, fallback: '/(app)/accounts', icon: 'filter' }}>
      <InfoNote text={t('accounts.unallocatedNote')} />
      {report.isLoading ? <SkeletonLoader rows={3} /> : null}
      {report.isError ? <ErrorState onRetry={() => { void report.refetch(); }} /> : null}
      {report.data && groups.every((group) => group.rows.length === 0) ? <AppText muted>{t('ledger.none')}</AppText> : null}
      {groups.filter((group) => group.rows.length > 0).map((group) => (
        <View key={group.side} style={{ gap: space.sm }}>
          <AppText weight="semibold">{group.title}</AppText>
          <ListGroup>
            {group.rows.map((row) => (
              <ListItem
                key={String(row.id)}
                icon="wallet"
                title={textOf(row, SIDES[group.side].name) || `#${String(row.id)}`}
                subtitle={l.day(textOf(row, 'date'))}
                right={<AppText weight="semibold" tabular>{money(textOf(row, 'unallocated_amount'))}</AppText>}
                onPress={() => router.push(`/(app)/accounts/document/${group.side}/${String(row.id)}` as '/(app)/accounts')}
              />
            ))}
          </ListGroup>
        </View>
      ))}
    </AppScreen>
  );
}

/** Searchable, dated and paged list of receipts or pump payments. */
export function DocumentListScreen({ side }: { side: DocumentSide }) {
  const { t } = useTranslation();
  const router = useRouter();
  const l = useLedger();
  const config = SIDES[side];
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [search, setSearch] = useState('');
  const query = [from ? `from=${from}` : '', to ? `to=${to}` : '', search.trim() ? `q=${encodeURIComponent(search.trim())}` : ''].filter(Boolean).join('&');
  const list = useInfiniteQuery({
    queryKey: l.key('accounting-list', config.path, query), enabled: l.read, retry: false,
    initialPageParam: 1,
    queryFn: ({ pageParam, signal }) => loadObject(`${config.path}?per_page=30&page=${pageParam}${query ? `&${query}` : ''}`, signal),
    getNextPageParam: (last, pages) => (last.has_more === true ? pages.length + 1 : undefined),
  });
  const title = t(side === 'receipt' ? 'accounts.receipts' : 'accounts.pumpPayments');
  if (!l.read) return <Denied title={title} />;
  const rows = (list.data?.pages ?? []).flatMap((page) => rowsOf(page[config.list]));
  const mayCreate = side === 'receipt' ? canManagePartyLedger(l.permissions) : canManagePumpLedger(l.permissions);
  return (
    <AppScreen
      scroll
      header={{ title, fallback: '/(app)/accounts', icon: side === 'receipt' ? 'collection' : 'payment' }}
      footer={mayCreate ? <AppButton label={t('masters.add')} trailing="›" onPress={() => router.push(`/(app)/accounts/entry?kind=${side}` as '/(app)/accounts')} /> : undefined}
    >
      <AppCard style={{ gap: space.md }}>
        <AppInput label={t('ledger.search')} value={search} onChangeText={setSearch} />
        <DateField label={t('accounts.fromDate')} value={from} onChange={setFrom} />
        <DateField label={t('accounts.toDate')} value={to} onChange={setTo} />
      </AppCard>
      {list.isLoading ? <SkeletonLoader rows={3} /> : null}
      {list.isError ? <ErrorState onRetry={() => { void list.refetch(); }} /> : null}
      {list.data && rows.length === 0 ? <AppText muted>{t('ledger.none')}</AppText> : null}
      {rows.length > 0 ? (
        <ListGroup>
          {rows.map((row) => (
            <ListItem
              key={String(row.id)}
              icon="document"
              title={textOf(row, config.name) || `#${String(row.id)}`}
              subtitle={[l.day(textOf(row, config.date)), valueLabel(t, textOf(row, 'status'))].filter(Boolean).join(' · ')}
              right={<AppText weight="semibold" tabular>{money(textOf(row, 'amount'))}</AppText>}
              onPress={() => router.push(`/(app)/accounts/document/${side}/${String(row.id)}` as '/(app)/accounts')}
            />
          ))}
        </ListGroup>
      ) : null}
      {list.hasNextPage ? <AppButton label={t('ledger.more')} variant="secondary" loading={list.isFetchingNextPage} onPress={() => { void list.fetchNextPage(); }} /> : null}
    </AppScreen>
  );
}

/** One receipt or pump payment: allocate what is left, or reverse the whole document. */
export function DocumentScreen({ side, id }: { side: DocumentSide; id: string }) {
  const { t } = useTranslation();
  const l = useLedger();
  const config = SIDES[side];
  const scope = `${side}.${id}`;
  const unconfirmed = useSavedSubmission(scope);
  const [action, setAction] = useState<SheetAction | null>(null);
  const detail = useQuery({
    queryKey: l.key('ledger-doc', side, id), enabled: l.read, retry: false,
    queryFn: async ({ signal }) => recordOf((await loadObject(`${config.path}/${id}`, signal))[config.one]),
  });
  const owner = textOf(detail.data ?? {}, config.owner);
  const targets = useQuery({ queryKey: l.key('ledger-doc', 'targets', side, owner), enabled: l.read && owner !== '', retry: false, queryFn: ({ signal }) => loadRows(config.targets(owner), config.targetKey, signal) });
  const title = t(side === 'receipt' ? 'ledger.receipt' : 'ledger.payment');
  if (!l.read) return <Denied title={title} />;
  const header = { title, fallback: `/(app)/accounts/${side === 'receipt' ? 'receipts' : 'pump-payments'}` as '/(app)/accounts', icon: side === 'receipt' ? 'collection' as const : 'payment' as const };
  const row = detail.data;
  if (!row) return <AppScreen header={header}>{detail.isError ? <ErrorState onRetry={() => { void detail.refetch(); }} /> : <SkeletonLoader rows={3} />}</AppScreen>;
  const status = textOf(row, 'status');
  const reversed = status === 'reversed';
  const left = textOf(row, 'unallocated_amount');
  const manage = side === 'receipt' ? canManagePartyLedger(l.permissions) : canManagePumpLedger(l.permissions);
  const mayReverse = manage || l.permissions.includes('accounting.reverse');
  const open = (targets.data ?? []).filter((item) => positive(textOf(item, 'outstanding_amount')) && (side === 'receipt' || Boolean(item.affects_payable)));
  const choices = open.map((item) => ({ id: String(item.id), label: [textOf(item, 'trip_number'), l.day(textOf(item, 'accounting_date')), textOf(item, 'due_date') ? t('ledger.dueOn', { date: l.day(textOf(item, 'due_date')) }) : '', money(textOf(item, 'outstanding_amount'))].filter(Boolean).join(' · ') }));
  return (
    <AppScreen scroll header={header}>
      <AppCard style={{ gap: space.md }}>
        <StatusBadge label={valueLabel(t, status)} tone={statusTone(status)} />
        <FactRows facts={[
          { label: t('ops.amount'), value: money(textOf(row, 'amount')) },
          { label: t('ledger.allocated'), value: money(textOf(row, 'allocated_amount')) },
          { label: t('ledger.notAllocated'), value: reversed ? '' : money(left) },
          { label: t('ops.entryDate'), value: l.day(textOf(row, config.date)) },
          { label: t('accounts.reference'), value: textOf(row, 'transaction_reference') },
          { label: t('ops.reason'), value: textOf(row, 'reversal_reason') },
        ]} />
      </AppCard>
      {reversed ? <InfoNote text={t('ledger.reversedNote')} /> : null}
      {unconfirmed ? <SubmissionPanel scope={scope} record={unconfirmed} onDone={l.refresh} /> : null}
      {unconfirmed === null && !reversed ? (
        <>
          {manage && positive(left) && choices.length > 0 ? (
            <AppButton label={t('ledger.allocate')} onPress={() => setAction({
              title: t('ledger.allocate'), path: `${config.path}/${id}/allocate`, saved: scope, note: t('ledger.allocateNote'),
              fields: [{ key: config.targetField, label: t(side === 'receipt' ? 'accounts.pick.receivable' : 'accounts.pick.payable'), type: 'choice', options: choices }, { key: 'amount', label: t('accounts.allocationAmount'), type: 'amount' }],
            })} />
          ) : null}
          {manage && positive(left) && targets.data && choices.length === 0 ? <AppText muted>{t('ledger.nothingToAllocate')}</AppText> : null}
          {mayReverse ? (
            <AppButton label={t('ledger.reverse')} variant="danger" onPress={() => setAction({
              title: t('ledger.reverse'), path: `${config.path}/${id}/reverse`, saved: scope, danger: true, note: t('ledger.reverseNote'),
              fields: [{ key: 'reason', label: t('ops.reason'), type: 'text' }],
            })} />
          ) : null}
        </>
      ) : null}
      <ActionSheet action={action} onClose={() => setAction(null)} onDone={l.refresh} />
    </AppScreen>
  );
}

/** Posts the opening balance already entered on a party or pump. */
export function OpeningBalanceScreen() {
  const { t } = useTranslation();
  const l = useLedger();
  const [side, setSide] = useState('party');
  const [id, setId] = useState('');
  const [action, setAction] = useState<SheetAction | null>(null);
  const allowed = l.authenticated && canManageAccounting(l.permissions);
  const scope = `opening.${side}.${id || 'none'}`;
  const unconfirmed = useSavedSubmission(scope);
  const dueField = side === 'party' ? [{ key: 'due_date', label: t('ledger.openingDue'), type: 'date' as const, optional: true }] : undefined;
  const base = `/accounting/${side === 'party' ? 'parties' : 'fuel-pumps'}/${id}/opening-balance`;
  const options = useQuery({ queryKey: l.key('masters-dropdowns'), enabled: allowed, retry: false, queryFn: ({ signal }) => loadDropdowns(signal) });
  const preview = useQuery({
    queryKey: l.key('ledger-doc', 'opening', side, id), enabled: allowed && id !== '', retry: false,
    queryFn: async ({ signal }) => recordOf((await loadObject(`${base}/preview`, signal)).opening_balance_preview),
  });
  const title = t('ledger.opening');
  if (!allowed) return <Denied title={title} />;
  const choices = (side === 'party' ? options.data?.parties : options.data?.fuel_pumps) ?? [];
  const amount = textOf(preview.data ?? {}, 'amount');
  const direction = textOf(preview.data ?? {}, 'side');
  const failure = readClassified(preview.error);
  return (
    <AppScreen scroll header={{ title, fallback: '/(app)/accounts', icon: 'document' }}>
      <InfoNote text={t('ledger.openingNote')} />
      <AppCard style={{ gap: space.md }}>
        <ChoiceChips value={side} onChange={(next) => { setSide(next); setId(''); }} options={[{ id: 'party', label: t('accounts.party') }, { id: 'pump', label: t('accounts.pumpName') }]} />
        <SelectInput label={t(side === 'party' ? 'accounts.party' : 'accounts.pumpName')} value={id} onChange={setId} options={choices.map((item) => ({ id: String(item.id), label: item.label }))} />
      </AppCard>
      {preview.isLoading ? <SkeletonLoader rows={2} /> : null}
      {preview.isError ? (failure?.code === 'zero_opening_balance' ? <AppText muted>{t('ledger.noOpening')}</AppText> : <ErrorState onRetry={() => { void preview.refetch(); }} />) : null}
      {preview.data ? (
        <AppCard>
          <FactRows facts={[
            { label: t('ops.amount'), value: money(amount) },
            { label: t('ledger.side'), value: direction ? t(direction === 'debit' ? 'accounts.debit' : 'accounts.credit') : '' },
          ]} />
        </AppCard>
      ) : null}
      {unconfirmed ? <SubmissionPanel scope={scope} record={unconfirmed} onDone={l.refresh} /> : null}
      {preview.data && unconfirmed === null ? (
        <AppButton label={t('ledger.postOpening')} onPress={() => setAction({ title: t('ledger.postOpening'), path: `${base}/post`, saved: scope, fields: dueField, note: `${money(amount)}. ${t('ledger.postOpeningNote')}` })} />
      ) : null}
      <ActionSheet action={action} onClose={() => setAction(null)} onDone={l.refresh} />
    </AppScreen>
  );
}
