import { useState } from 'react';
import { View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { shouldEndSession } from '@/api/errors';
import { api } from '@/api/runtime';
import { AttachmentField } from '@/features/documents/AttachmentField';
import { sharePrivateAttachment, type PickedDocument } from '@/features/documents/privateFile';
import { useUploadOnce } from '@/features/documents/useUploadOnce';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { ConfirmationDialog } from '@/components/ConfirmationDialog';
import { DateField } from '@/components/DateField';
import { ErrorState } from '@/components/ErrorState';
import { FactRows } from '@/components/FactRows';
import { InfoNote } from '@/components/InfoNote';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SectionHeader } from '@/components/SectionHeader';
import { SelectInput } from '@/components/SelectInput';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { StatusBadge } from '@/components/StatusBadge';
import { showSuccess } from '@/components/Toast';
import { loadObject, loadRows, recordOf } from '@/features/accounting/accountingApi';
import { hasPermission } from '@/features/accounting/contract';
import { importFastagStatement, statementImportScope } from '@/features/accounting/guardedActions';
import { loadDropdowns } from '@/features/masters/masterApi';
import { readableDate } from '@/features/masters/presentation';
import { mutationRefusedOffline, textOf } from '@/features/operations/contract';
import { readClassified } from '@/features/operations/operationsApi';
import { ActionSheet, type SheetAction } from '@/features/shared/ActionSheet';
import { useSendOnce } from '@/features/shared/useSendOnce';
import { tenantKey } from '@/session/identityBoundary';
import { useMutationGuard } from '@/session/useMutationGuard';
import { useTenantScope } from '@/session/useTenantScope';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { useTheme } from '@/theme/ThemeProvider';
import { space } from '@/theme/tokens';
import { formatInr } from '@/utils/money';

type Row = Record<string, unknown>;
type Post = { title: string; body?: string; path: string; data?: Row; danger?: boolean };

const rowsOf = (value: unknown): Row[] => (Array.isArray(value) ? (value as Row[]) : []);
const money = (value: string) => (value ? formatInr(value) : '');
const today = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata' }).format(new Date());
const FIELDS = ['transaction_at', 'amount', 'debit', 'credit', 'transaction_type', 'external_transaction_id', 'vehicle_registration', 'plaza_name', 'external_tag_id', 'original_reference'];

function useFastag(read: string[]) {
  const client = useQueryClient();
  const { userId, companyId, permissions, authenticated } = useTenantScope();
  const locale = usePreferenceStore((state) => state.locale);
  return {
    permissions,
    userId,
    companyId,
    allowed: authenticated && hasPermission(permissions, ...(read as [string])),
    key: (...parts: (string | number)[]) => tenantKey({ userId, companyId }, ...(parts as [string])),
    day: (value: string) => (value ? readableDate(value.slice(0, 10), locale) : ''),
    refresh: async () => {
      for (const name of ['fastag', 'fastag-wallets', 'accounting-list', 'statement']) {
        await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, name) });
      }
    },
  };
}

/** Confirms one POST and sends it once. Each of these is safe to repeat on the server. */
function usePost(done: (data: Row) => Promise<unknown> | void) {
  const { t } = useTranslation();
  const online = useConnectivityStore((state) => state.online);
  const sendOnce = useSendOnce();
  const [pending, setPending] = useState<Post | null>(null);
  const [offline, setOffline] = useState(false);
  const send = useMutation({
    mutationFn: async (post: Post) => (await api.request<Row>({ method: 'POST', path: post.path, body: post.data })).data,
    onSuccess: async (data) => { await done(data); },
  });
  const failure = readClassified(send.error);
  return {
    busy: send.isPending,
    problem: offline ? t('ops.offline') : failure && !shouldEndSession(failure) ? failure.message : '',
    ask: (post: Post) => {
      send.reset();
      const refused = mutationRefusedOffline(online);
      setOffline(refused);
      if (!refused) setPending(post);
    },
    dialog: (
      <ConfirmationDialog
        visible={pending !== null}
        title={pending?.title ?? ''}
        body={pending?.body}
        tone={pending?.danger ? 'danger' : 'primary'}
        onCancel={() => setPending(null)}
        onConfirm={() => {
          const post = pending;
          setPending(null);
          if (post) sendOnce((settled) => send.mutate(post, { onSettled: settled }));
        }}
      />
    ),
  };
}

function Problem({ text }: { text: string }) {
  const { colors } = useTheme();
  return text ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{text}</AppText> : null;
}

function Denied({ title }: { title: string }) {
  const router = useRouter();
  return <AppScreen header={{ title, fallback: '/(app)/accounts', icon: 'toll' }}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
}

/** What the provider showed, with its evidence. Recording one never changes the books. */
function BalanceChecks({ id, onRecord }: { id: string; onRecord: (action: SheetAction) => void }) {
  const { t } = useTranslation();
  const f = useFastag(['fastag.read', 'fastag.manage']);
  const locale = usePreferenceStore((state) => state.locale);
  const checks = useQuery({ queryKey: f.key('fastag', 'checks', id), enabled: f.allowed, retry: false, queryFn: ({ signal }) => loadRows(`/accounting/fastag-accounts/${id}/balance-checks`, 'balance_checks', signal) });
  const [file, setFile] = useState<PickedDocument | null>(null);
  const [uploadOnce, forgetUpload] = useUploadOnce();
  // Saving waits until the chosen photo or file has been read.
  const [reading, setReading] = useState(false);
  // The file is stored first; the record then names it.
  const record = useMutation({
    mutationFn: async () => (file ? Number(recordOf((await uploadOnce('/attachments', file, { purpose: 'fastag_balance', category: 'fastag/balance' })).attachment)?.id) : undefined),
    onSuccess: (attachmentId) => onRecord({
      title: t('rep.recordCheck'), path: `/accounting/fastag-accounts/${id}/balance-checks`, note: attachmentId ? `${t('rep.checkNote')} ${t('rep.fileAttached')}` : t('rep.checkNote'),
      ...(attachmentId ? { extra: { attachment_id: attachmentId } } : {}),
      fields: [
        { key: 'as_of_date', label: t('rep.col.date'), type: 'date', initial: new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata' }).format(new Date()) },
        { key: 'provider_balance', label: t('fastag.bank'), type: 'amount' },
        { key: 'evidence_reference', label: t('rep.evidence'), type: 'text' },
        { key: 'note', label: t('rep.note'), type: 'text', optional: true },
      ],
    }),
  });
  const openFile = useMutation({ mutationFn: (attachmentId: number) => sharePrivateAttachment(attachmentId) });
  // A saved check consumes the chosen file.
  const count = checks.data?.length ?? 0;
  const [seen, setSeen] = useState(count);
  if (seen !== count) {
    setSeen(count);
    if (count > seen && file) {
      setFile(null);
      forgetUpload();
    }
  }
  return (
    <>
      {(checks.data ?? []).slice(0, 5).map((check) => (
        <AppCard key={String(check.id)} style={{ gap: space.sm }}>
          <FactRows facts={[
            { label: t('rep.col.date'), value: readableDate(textOf(check, 'as_of_date'), locale) },
            { label: t('fastag.bank'), value: money(textOf(check, 'provider_balance')) },
            { label: t('fastag.calculated'), value: money(textOf(check, 'book_balance')) },
            { label: t('fastag.difference'), value: money(textOf(check, 'difference')) },
            { label: t('rep.evidence'), value: textOf(check, 'evidence_reference') },
          ]} />
          {check.attachment_id ? <AppButton label={t('rep.openEvidence')} variant="ghost" onPress={() => openFile.mutate(Number(check.attachment_id))} /> : null}
        </AppCard>
      ))}
      <AppText variant="caption" muted>{t('rep.checkNote')}</AppText>
      {f.permissions.includes('fastag.manage') ? (
        <>
          <AttachmentField file={file} onChange={setFile} onBusyChange={setReading} />
          {record.isError || openFile.isError ? <AppText accessibilityLiveRegion="polite">{readClassified(record.error ?? openFile.error)?.message || t('rep.failed')}</AppText> : null}
          <AppButton label={t('rep.recordCheck')} variant="secondary" loading={record.isPending || reading} disabled={record.isPending} onPress={() => record.mutate()} />
        </>
      ) : null}
    </>
  );
}

/** Vehicle mapping and the wallet's balance check. */
export function FastagWalletScreen({ id }: { id: string }) {
  const { t } = useTranslation();
  const f = useFastag(['fastag.read', 'fastag.manage']);
  const [action, setAction] = useState<SheetAction | null>(null);
  const mappings = useQuery({ queryKey: f.key('fastag', 'mappings', id), enabled: f.allowed, retry: false, queryFn: ({ signal }) => loadRows(`/accounting/fastag-accounts/${id}/vehicle-mappings`, 'mappings', signal) });
  const balance = useQuery({ queryKey: f.key('fastag', 'balance', id), enabled: f.allowed, retry: false, queryFn: async ({ signal }) => recordOf((await loadObject(`/accounting/fastag-accounts/${id}/balance-reconciliation`, signal)).balance_reconciliation) });
  const options = useQuery({ queryKey: f.key('masters-dropdowns'), enabled: f.allowed, retry: false, queryFn: ({ signal }) => loadDropdowns(signal) });
  const wallets = useQuery({ queryKey: f.key('fastag-wallets'), enabled: f.allowed, retry: false, queryFn: ({ signal }) => loadRows('/accounting/fastag-accounts', 'fastag_accounts', signal) });
  const wallet = (wallets.data ?? []).find((item) => String(item.id) === id);
  const closed = textOf(wallet ?? {}, 'status') === 'closed';
  const vehicles = (options.data?.vehicles ?? []).map((item) => ({ id: String(item.id), label: item.label }));
  const title = t('fastag.walletTitle');
  if (!f.allowed) return <Denied title={title} />;
  const row = balance.data ?? {};
  const value = (key: string) => money(textOf(row, key)) || t('fastag.unknown');
  return (
    <AppScreen scroll header={{ title, fallback: `/(app)/accounts/statement/fastag/${id}` as '/(app)/accounts', icon: 'toll' }}>
      {wallet ? (
        <AppCard style={{ gap: space.sm }}>
          <AppText weight="semibold">{textOf(wallet, 'name')}</AppText>
          <StatusBadge label={t(closed ? 'ledger.closed' : 'ledger.open')} tone={closed ? 'neutral' : 'success'} />
          {closed ? <AppText muted>{t('ledger.closedNote')}</AppText> : null}
          {f.permissions.includes('fastag.manage') ? (
            <>
              <AppButton label={t('ledger.editWallet')} variant="secondary" onPress={() => setAction({
                title: t('ledger.editWallet'), path: `/accounting/fastag-accounts/${id}`, method: 'PATCH',
                fields: [{ key: 'name', label: t('accounts.name'), type: 'text', initial: textOf(wallet, 'name') }, { key: 'provider_name', label: t('accounts.provider'), type: 'text', initial: textOf(wallet, 'provider_name'), optional: true }],
              })} />
              <AppButton label={t(closed ? 'ledger.reopen' : 'ledger.close')} variant={closed ? 'secondary' : 'danger'} onPress={() => setAction({
                title: t(closed ? 'ledger.reopen' : 'ledger.close'), path: `/accounting/fastag-accounts/${id}`, method: 'PATCH', danger: !closed,
                note: t(closed ? 'ledger.reopenNote' : 'ledger.closeNote'), extra: { status: closed ? 'active' : 'closed' },
              })} />
            </>
          ) : null}
        </AppCard>
      ) : null}
      <SectionHeader title={t('fastag.balanceCheck')} />
      <BalanceChecks id={id} onRecord={setAction} />
      {balance.isError ? <ErrorState onRetry={() => { void balance.refetch(); }} /> : null}
      {balance.data ? (
        <AppCard style={{ gap: space.md }}>
          <FactRows facts={[
            { label: t('fastag.opening'), value: value('opening_balance') },
            { label: t('fastag.recharges'), value: value('recharges') },
            { label: t('fastag.tolls'), value: value('wallet_toll_deductions') },
            { label: t('fastag.refunds'), value: value('refunds') },
            { label: t('fastag.calculated'), value: value('calculated_closing_balance') },
            { label: t('fastag.bank'), value: value('provider_verified_balance') },
            { label: t('fastag.difference'), value: value('reconciliation_difference') },
            { label: t('fastag.unmatchedRows'), value: textOf(row, 'unmatched_staged_count') },
          ]} />
          <AppText variant="caption" muted>{t('fastag.balanceNote')}</AppText>
        </AppCard>
      ) : <SkeletonLoader rows={3} />}
      <SectionHeader title={t('fastag.vehicles')} />
      {mappings.isError ? <ErrorState onRetry={() => { void mappings.refetch(); }} /> : null}
      {mappings.data?.length === 0 ? <AppText muted>{t('fastag.noVehicles')}</AppText> : null}
      {(mappings.data ?? []).map((mapping) => (
        <AppCard key={String(mapping.id)}>
          <FactRows facts={[
            { label: t('accounts.vehicle'), value: vehicles.find((item) => item.id === String(mapping.vehicle_id))?.label ?? `#${String(mapping.vehicle_id)}` },
            { label: t('fastag.tagId'), value: textOf(mapping, 'external_tag_id') || textOf(mapping, 'masked_tag_id') },
            { label: t('fastag.from'), value: f.day(textOf(mapping, 'effective_from')) },
            { label: t('fastag.to'), value: f.day(textOf(mapping, 'effective_to')) },
          ]} />
        </AppCard>
      ))}
      {f.permissions.includes('fastag.manage') && !closed ? (
        <AppButton label={t('fastag.mapVehicle')} onPress={() => setAction({
          title: t('fastag.mapVehicle'), path: '/accounting/fastag/vehicle-mappings', note: t('fastag.mapNote'), extra: { fastag_account_id: Number(id) },
          fields: [
            { key: 'vehicle_id', label: t('accounts.vehicle'), type: 'choice', options: vehicles },
            { key: 'effective_from', label: t('fastag.from'), type: 'date', initial: today() },
            { key: 'external_tag_id', label: t('fastag.tagId'), type: 'text', optional: true },
          ],
        })} />
      ) : null}
      <ActionSheet action={action} onClose={() => setAction(null)} onDone={f.refresh} />
    </AppScreen>
  );
}

export function FastagImportsScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const online = useConnectivityStore((state) => state.online);
  const f = useFastag(['fastag.import', 'fastag.manage']);
  const [wallet, setWallet] = useState('');
  const [notice, setNotice] = useState('');
  const guard = useMutationGuard(statementImportScope, t('error.body'));
  const imports = useQuery({ queryKey: f.key('fastag', 'imports'), enabled: f.allowed, retry: false, queryFn: ({ signal }) => loadRows('/accounting/fastag/statement-imports', 'statement_imports', signal) });
  const wallets = useQuery({ queryKey: f.key('fastag-wallets'), enabled: f.allowed, retry: false, queryFn: ({ signal }) => loadRows('/accounting/fastag-accounts', 'fastag_accounts', signal) });
  const title = t('accounts.imports');
  if (!f.allowed) return <Denied title={title} />;
  const upload = () => {
    setNotice('');
    if (mutationRefusedOffline(online)) return setNotice(t('ops.offline'));
    if (!wallet) return setNotice(t('fastag.chooseWallet'));
    void guard.submit((assertCurrent) => importFastagStatement(assertCurrent, wallet), (importId) => {
      if (!importId) return;
      void f.refresh();
      router.push(`/(app)/accounts/fastag-imports/${importId}` as '/(app)/accounts');
    });
  };
  return (
    <AppScreen art="fastag" scroll header={{ title, fallback: '/(app)/accounts', icon: 'toll' }}>
      <InfoNote text={t('accounts.importNote')} />
      <AppCard style={{ gap: space.md }}>
        <SelectInput required label={t('accounts.wallet')} value={wallet} onChange={setWallet} options={(wallets.data ?? []).map((row) => ({ id: String(row.id), label: textOf(row, 'name') }))} />
        <Problem text={guard.error ?? notice} />
        <AppButton label={t('accounts.uploadStatement')} loading={guard.submitting} onPress={upload} />
      </AppCard>
      {imports.isLoading ? <SkeletonLoader rows={3} /> : null}
      {imports.isError ? <ErrorState onRetry={() => { void imports.refetch(); }} /> : null}
      {(imports.data ?? []).map((row) => (
        <AppCard key={String(row.id)} style={{ gap: space.sm }}>
          <AppText weight="semibold">{textOf(row, 'original_filename')}</AppText>
          <StatusBadge label={t(`fastag.status.${textOf(row, 'status')}`, { defaultValue: textOf(row, 'status') })} tone={textOf(row, 'status') === 'staged' ? 'success' : 'neutral'} />
          <AppButton label={t('fastag.open')} variant="secondary" onPress={() => router.push(`/(app)/accounts/fastag-imports/${String(row.id)}` as '/(app)/accounts')} />
        </AppCard>
      ))}
    </AppScreen>
  );
}

/** Column mapping, preview, check and import of one uploaded statement. */
export function FastagImportScreen({ id }: { id: string }) {
  const { t } = useTranslation();
  const router = useRouter();
  const f = useFastag(['fastag.import', 'fastag.manage']);
  const [chosen, setChosen] = useState<Record<string, string>>({});
  const [checked, setChecked] = useState<Row | null>(null);
  const path = `/accounting/fastag/statement-imports/${id}`;
  const detail = useQuery({ queryKey: f.key('fastag', 'import', id), enabled: f.allowed, retry: false, queryFn: async ({ signal }) => recordOf((await loadObject(path, signal)).statement_import) });
  const preview = usePost(async () => { setChecked(null); await f.refresh(); setChosen({}); });
  const check = usePost((data) => { setChecked(recordOf(data.statement_import)); });
  const stage = usePost(async () => { setChecked(null); showSuccess(t('common.saved')); await f.refresh(); });
  const title = t('fastag.importTitle');
  if (!f.allowed) return <Denied title={title} />;
  const header = { title, fallback: '/(app)/accounts/fastag-imports' as '/(app)/accounts', icon: 'toll' as const };
  const row = detail.data;
  if (!row) {
    return <AppScreen header={header}>{detail.isError ? <ErrorState onRetry={() => { void detail.refetch(); }} /> : <SkeletonLoader rows={4} />}</AppScreen>;
  }
  const data = recordOf(row.preview) ?? {};
  const headers = (Array.isArray(data.headers) ? data.headers : []).map((value) => String(value ?? '')).filter(Boolean);
  const resolved = (recordOf(data.resolved_indexes) ?? {}) as Record<string, number>;
  const sample = rowsOf(data.mapped_sample);
  const status = textOf(row, 'status');
  const staged = status === 'staged';
  const valueOf = (field: string) => chosen[field] ?? (resolved[field] !== undefined ? String((data.headers as unknown[])[resolved[field]] ?? '') : '');
  const columnMap = Object.fromEntries(FIELDS.map((field) => [field, valueOf(field)]).filter(([, header]) => header));
  const result = checked ?? (staged ? row : null);
  const issues = rowsOf(result?.issues);
  const dirty = Object.keys(chosen).length > 0;
  return (
    <AppScreen scroll header={{ ...header, subtitle: textOf(row, 'original_filename') }}>
      <StatusBadge label={t(`fastag.status.${status}`, { defaultValue: status })} tone={staged ? 'success' : 'neutral'} />
      {row.duplicate_content === true && !staged ? <InfoNote text={t('fastag.sameFile')} /> : null}
      {!staged ? (
        <>
          <SectionHeader title={t('fastag.columns')} subtitle={t('fastag.columnsNote')} />
          <AppCard style={{ gap: space.md }}>
            {FIELDS.map((field) => (
              <SelectInput key={field} label={t(`fastag.field.${field}`)} value={valueOf(field)} onChange={(next) => { setChosen((current) => ({ ...current, [field]: next })); setChecked(null); }}
                options={[{ id: '', label: t('fastag.notInFile') }, ...headers.map((header) => ({ id: header, label: header }))]} />
            ))}
          </AppCard>
          <Problem text={preview.problem} />
          <AppButton label={t('fastag.preview')} variant="secondary" loading={preview.busy} onPress={() => preview.ask({ title: t('fastag.preview'), path: `${path}/preview`, data: { column_map: columnMap } })} />
        </>
      ) : null}
      {!staged && sample.length > 0 ? (
        <>
          <SectionHeader title={t('fastag.sample')} />
          {sample.slice(0, 5).map((item) => {
            const normal = recordOf(item.normalized) ?? {};
            return (
              <AppCard key={String(item.row)}>
                <FactRows facts={[
                  { label: t('fastag.row'), value: String(item.row) },
                  { label: t('fastag.field.transaction_at'), value: f.day(textOf(normal, 'transaction_at')) || t('fastag.unknown') },
                  { label: t('fastag.field.amount'), value: money(textOf(normal, 'amount')) },
                  { label: t('fastag.field.transaction_type'), value: t(`fastag.type.${textOf(normal, 'transaction_type')}`, { defaultValue: textOf(normal, 'transaction_type') }) },
                  { label: t('fastag.field.plaza_name'), value: textOf(normal, 'plaza_name') },
                  { label: t('fastag.field.vehicle_registration'), value: textOf(normal, 'vehicle_registration_raw') },
                ]} />
              </AppCard>
            );
          })}
          <Problem text={check.problem} />
          <AppButton label={t('fastag.check')} loading={check.busy} disabled={dirty} onPress={() => check.ask({ title: t('fastag.check'), path: `${path}/validate`, data: { dry_run: true } })} />
        </>
      ) : null}
      {result ? (
        <>
          <SectionHeader title={t(staged ? 'fastag.imported' : 'fastag.checkResult')} />
          <AppCard>
            <FactRows facts={[
              { label: t('fastag.rows'), value: textOf(result, 'row_count') },
              { label: t(staged ? 'fastag.importedRows' : 'fastag.readyRows'), value: textOf(result, 'staged_count') },
              { label: t('fastag.problemRows'), value: textOf(result, 'issue_count') },
            ]} />
          </AppCard>
          {result.overlapping_range === true ? <InfoNote text={t('fastag.overlap')} /> : null}
          {issues.slice(0, 20).map((issue) => (
            <AppText key={`${String(issue.row)}-${String(issue.code)}`} muted>{`${t('fastag.row')} ${String(issue.row)}: ${t(`fastag.issue.${String(issue.code)}`, { defaultValue: String(issue.message ?? '') })}`}</AppText>
          ))}
        </>
      ) : null}
      {checked && !staged && textOf(checked, 'staged_count') !== '0' ? (
        <>
          <Problem text={stage.problem} />
          <AppButton label={t('fastag.importRows')} loading={stage.busy} onPress={() => stage.ask({ title: t('fastag.importRows'), body: t('fastag.importNote'), path: `${path}/validate` })} />
        </>
      ) : null}
      {staged ? <AppButton label={t('accounts.reconciliation')} onPress={() => router.push({ pathname: '/(app)/accounts/fastag-reconciliation', params: { import: id } })} /> : null}
      {preview.dialog}{check.dialog}{stage.dialog}
    </AppScreen>
  );
}

/** Statement rows against entries: match, allocate to a trip or day entry, review differences, approve. */
export function FastagReconciliationScreen({ importId = '' }: { importId?: string }) {
  const { t } = useTranslation();
  const f = useFastag(['fastag.read', 'fastag.manage', 'fastag.reconcile']);
  const [selected, setSelected] = useState<number[]>([]);
  const [aggregate, setAggregate] = useState('');
  const [show, setShow] = useState('open');
  const rows = useQuery({
    queryKey: f.key('fastag', 'recon', importId), enabled: f.allowed, retry: false,
    queryFn: ({ signal }) => loadRows(`/accounting/fastag/reconciliation${importId ? `?statement_import_id=${importId}` : ''}`, 'staged_transactions', signal),
  });
  const all = rows.data ?? [];
  const picked = all.filter((row) => selected.includes(Number(row.id)));
  const walletId = textOf(picked[0] ?? {}, 'fastag_account_id');
  const statement = useQuery({ queryKey: f.key('fastag', 'aggregates', walletId), enabled: f.allowed && walletId !== '', retry: false, queryFn: ({ signal }) => loadObject(`/accounting/fastag-accounts/${walletId}/statement`, signal) });
  const post = usePost(async () => { setSelected([]); setAggregate(''); showSuccess(t('common.saved')); await f.refresh(); });
  const title = t('accounts.reconciliation');
  if (!f.allowed) return <Denied title={title} />;
  const may = f.permissions.includes('fastag.manage') || f.permissions.includes('fastag.reconcile');
  const base = '/accounting/fastag/reconciliation';
  const aggregates = rowsOf(statement.data?.transactions).filter((row) => textOf(row, 'type') === 'toll' && textOf(row, 'granularity') !== 'individual_transaction');
  const done = (row: Row) => textOf(row, 'reconciliation_status') === 'matched';
  const listed = all.filter((row) => (show === 'all' ? true : !done(row)));
  return (
    <AppScreen scroll header={{ title, fallback: '/(app)/accounts', icon: 'toll' }}>
      <InfoNote text={t('fastag.reconRule')} />
      <SelectInput label={t('fastag.show')} value={show} onChange={setShow} options={[{ id: 'open', label: t('fastag.openRows') }, { id: 'all', label: t('fastag.allRows') }]} />
      <Problem text={post.problem} />
      {rows.isLoading ? <SkeletonLoader rows={4} /> : null}
      {rows.isError ? <ErrorState onRetry={() => { void rows.refetch(); }} /> : null}
      {rows.data && listed.length === 0 ? <AppText muted>{t('fastag.nothingOpen')}</AppText> : null}
      {selected.length > 0 ? (
        <AppCard style={{ gap: space.md }}>
          <AppText weight="semibold">{t('fastag.selected', { count: selected.length })}</AppText>
          {statement.data && aggregates.length === 0 ? <AppText muted>{t('fastag.noAggregate')}</AppText> : (
            <SelectInput label={t('fastag.aggregateEntry')} value={aggregate} onChange={setAggregate}
              options={aggregates.map((row) => ({ id: String(row.id), label: `${f.day(textOf(row, 'date'))} · ${money(textOf(row, 'amount'))}` }))} />
          )}
          <AppButton label={t('fastag.allocate')} disabled={!aggregate || post.busy} onPress={() => post.ask({ title: t('fastag.allocate'), body: t('fastag.allocateNote'), path: `${base}/allocate-aggregate`, data: { manual_fastag_transaction_id: Number(aggregate), staged_transaction_ids: selected } })} />
        </AppCard>
      ) : null}
      {listed.map((row) => {
        const link = recordOf(row.link);
        const toll = textOf(row, 'transaction_type') === 'toll';
        const state = textOf(row, 'reconciliation_status');
        const matchState = textOf(link ?? {}, 'match_status');
        const linkPath = `${base}/${textOf(link ?? {}, 'id')}`;
        const difference = textOf(link ?? {}, 'difference_amount');
        const differs = /[1-9]/.test(difference);
        const pending = textOf(link ?? {}, 'approval_status') === 'pending';
        const noEntry = link !== null && matchState === 'unmatched';
        const rowId = Number(row.id);
        const open = may && !done(row);
        const summary = `${f.day(textOf(row, 'transaction_at'))} · ${money(textOf(row, 'amount'))}`;
        return (
          <AppCard key={rowId} style={{ gap: space.sm }}>
            <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: space.md }}>
              <AppText weight="semibold" style={{ flex: 1 }}>{[t(`fastag.type.${textOf(row, 'transaction_type')}`, { defaultValue: textOf(row, 'transaction_type') }), textOf(row, 'plaza_name')].filter(Boolean).join(' · ')}</AppText>
              <AppText weight="bold" tabular>{money(textOf(row, 'amount'))}</AppText>
            </View>
            <AppText muted>{[f.day(textOf(row, 'transaction_at')), textOf(row, 'external_transaction_id').startsWith('FILE-') ? '' : textOf(row, 'external_transaction_id')].filter(Boolean).join(' · ')}</AppText>
            <StatusBadge label={t(`fastag.recon.${state}`, { defaultValue: state })} tone={done(row) ? 'success' : state === 'review_required' ? 'warning' : 'neutral'} />
            {!toll ? <AppText muted>{t('fastag.notExpense')}</AppText> : null}
            {link && textOf(link, 'manual_amount') ? (
              <FactRows facts={[
                { label: t('fastag.entryAmount'), value: money(textOf(link, 'manual_amount')) },
                { label: t('fastag.statementAmount'), value: money(textOf(link, 'staged_total')) },
                { label: t('fastag.difference'), value: money(difference) },
              ]} />
            ) : null}
            {open && toll && !pending ? (
              <>
                <AppButton label={t('accounts.suggest')} variant="secondary" disabled={post.busy} onPress={() => post.ask({ title: t('accounts.suggest'), body: summary, path: `${base}/suggest-individual/${rowId}` })} />
                <AppButton label={t(selected.includes(rowId) ? 'fastag.unselect' : 'fastag.select')} variant="ghost" onPress={() => {
                  setAggregate('');
                  setSelected((current) => (current.includes(rowId) ? current.filter((value) => value !== rowId)
                    // One allocation covers rows of one wallet.
                    : [...current.filter((value) => textOf(all.find((item) => Number(item.id) === value) ?? {}, 'fastag_account_id') === textOf(row, 'fastag_account_id')), rowId]));
                }} />
              </>
            ) : null}
            {open && toll && noEntry ? (
              <>
                <AppText muted>{t('fastag.noEntry')}</AppText>
                <AppButton label={t('fastag.recordExpense')} disabled={post.busy} onPress={() => post.ask({ title: t('fastag.recordExpense'), body: `${summary}\n${t('fastag.recordNote')}`, path: `${linkPath}/approve`, data: { create_journal: true } })} />
              </>
            ) : null}
            {open && link && pending ? (
              <>
                {differs && matchState === 'review_required' ? (
                  <>
                    <AppText muted>{t('fastag.differenceNote')}</AppText>
                    <AppButton label={t('fastag.confirmDifference')} variant="secondary" disabled={post.busy} onPress={() => post.ask({ title: t('fastag.confirmDifference'), body: `${t('fastag.difference')}: ${money(difference)}\n${t('fastag.differenceNote')}`, path: `${linkPath}/review`, data: { decision: 'confirm' } })} />
                  </>
                ) : (
                  <AppButton label={t('accounts.approveLink')} disabled={post.busy} onPress={() => post.ask({ title: t('accounts.approveLink'), body: `${summary}\n${t('fastag.linkNote')}`, path: `${linkPath}/approve`, data: { create_journal: false } })} />
                )}
                <AppButton label={t('fastag.reject')} variant="ghost" disabled={post.busy} onPress={() => post.ask({ title: t('fastag.reject'), body: summary, path: `${linkPath}/review`, data: { decision: 'reject' }, danger: true })} />
              </>
            ) : null}
          </AppCard>
        );
      })}
      {post.dialog}
    </AppScreen>
  );
}

export function FastagTollReportScreen() {
  const { t } = useTranslation();
  const f = useFastag(['fastag.read', 'fastag.manage']);
  const [from, setFrom] = useState(`${today().slice(0, 8)}01`);
  const [to, setTo] = useState(today());
  const report = useQuery({
    queryKey: f.key('fastag', 'tolls', from, to), enabled: f.allowed, retry: false,
    queryFn: async ({ signal }) => recordOf((await loadObject(`/accounting/fastag/vehicle-toll-report?${[from ? `from=${from}` : '', to ? `to=${to}` : ''].filter(Boolean).join('&')}`, signal)).vehicle_toll_report),
  });
  const title = t('fastag.tollReport');
  if (!f.allowed) return <Denied title={title} />;
  const vehicles = rowsOf(report.data?.vehicles);
  return (
    <AppScreen scroll header={{ title, fallback: '/(app)/accounts', icon: 'toll' }}>
      <InfoNote text={t('fastag.reportNote')} />
      <AppCard style={{ gap: space.md }}>
        <DateField label={t('fastag.from')} value={from} onChange={setFrom} />
        <DateField label={t('fastag.to')} value={to} onChange={setTo} />
      </AppCard>
      {report.isLoading ? <SkeletonLoader rows={3} /> : null}
      {report.isError ? <ErrorState onRetry={() => { void report.refetch(); }} /> : null}
      {report.data ? <AppCard><FactRows facts={[{ label: t('fastag.netTotal'), value: money(textOf(report.data, 'net_toll_total')) }]} /></AppCard> : null}
      {report.data && vehicles.length === 0 ? <AppText muted>{t('fastag.noTolls')}</AppText> : null}
      {vehicles.map((row) => (
        <AppCard key={String(row.vehicle_id)} style={{ gap: space.sm }}>
          <AppText weight="semibold">{textOf(row, 'registration_number') || t('fastag.noVehicle')}</AppText>
          <FactRows facts={[
            { label: t('fastag.tollCount'), value: textOf(row, 'count') },
            { label: t('fastag.tolls'), value: money(textOf(row, 'tolls')) },
            { label: t('fastag.refunds'), value: money(textOf(row, 'refunds')) },
            { label: t('fastag.netTotal'), value: money(textOf(row, 'net')) },
          ]} />
        </AppCard>
      ))}
    </AppScreen>
  );
}
