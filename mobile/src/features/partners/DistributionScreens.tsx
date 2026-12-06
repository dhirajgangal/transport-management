import { useState } from 'react';
import { View } from 'react-native';
import { useRouter } from 'expo-router';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery } from '@tanstack/react-query';

import { api } from '@/api/runtime';
import { AppButton } from '@/components/AppButton';
import { AppCard } from '@/components/AppCard';
import { AppInput } from '@/components/AppInput';
import { AppScreen } from '@/components/AppScreen';
import { AppText } from '@/components/AppText';
import { ConfirmationDialog } from '@/components/ConfirmationDialog';
import { showSuccess } from '@/components/Toast';
import { DateField } from '@/components/DateField';
import { FactRows } from '@/components/FactRows';
import { InfoNote } from '@/components/InfoNote';
import { ListGroup, ListItem } from '@/components/ListItem';
import { PermissionDeniedState } from '@/components/PermissionDeniedState';
import { SectionHeader } from '@/components/SectionHeader';
import { SelectInput } from '@/components/SelectInput';
import { ErrorState } from '@/components/ErrorState';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { StatusBadge } from '@/components/StatusBadge';
import { loadObject, loadRows, recordOf } from '@/features/accounting/accountingApi';
import { hasPermission } from '@/features/accounting/contract';
import { ExportButtons } from '@/features/accounting/ExportButtons';
import { loadDropdowns } from '@/features/masters/masterApi';
import { readableDate } from '@/features/masters/presentation';
import { ChoiceChips } from '@/features/operations/ChoiceChips';
import { textOf } from '@/features/operations/contract';
import { readClassified } from '@/features/operations/operationsApi';
import { tenantKey } from '@/session/identityBoundary';
import { useOperationRequest } from '@/session/useOperationRequest';
import { useTenantScope } from '@/session/useTenantScope';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { useTheme } from '@/theme/ThemeProvider';
import { space } from '@/theme/tokens';
import { formatInr } from '@/utils/money';

type Row = Record<string, unknown>;
type Member = { partnerId: string; percent: string };
export type Stage = { name: string; basis: string; method: string; members: Member[] };

const blankStage = (): Stage => ({ name: '', basis: 'remaining_result', method: 'percentage', members: [{ partnerId: '', percent: '' }] });
const rowsOf = (value: unknown): Row[] => (Array.isArray(value) ? value : []).map(recordOf).filter((row): row is Row => row !== null);
const trimPercent = (value: string) => (value.includes('.') ? value.replace(/\.?0+$/, '') : value);

/** Percentages stay as text; the server does the arithmetic and the 100% checks. */
export function stagesPayload(stages: Stage[]) {
  return stages.map((stage, index) => ({
    sort_order: index + 1,
    name: stage.name.trim(),
    stage_key: `stage_${index + 1}`,
    calculation_basis: stage.basis,
    allocation_method: stage.method,
    members: stage.members.map((member, at) => ({
      partner_id: Number(member.partnerId),
      sort_order: at + 1,
      ...(stage.method === 'percentage' ? { percentage: member.percent.trim() } : {}),
    })),
  }));
}

export const stagesComplete = (stages: Stage[]) => stages.length > 0 && stages.every((stage) => stage.name.trim() !== ''
  && stage.members.every((member) => member.partnerId !== '' && (stage.method !== 'percentage' || /^\d{1,3}(\.\d{1,6})?$/.test(member.percent.trim()))));

function useDistribution() {
  const { userId, companyId, permissions, authenticated } = useTenantScope();
  const allowed = authenticated && hasPermission(permissions, 'distribution.schemes.read', 'distribution.schemes.manage');
  const manage = allowed && hasPermission(permissions, 'distribution.schemes.manage');
  const key = (...parts: string[]) => tenantKey({ userId, companyId }, ...(parts as [string]));
  const options = useQuery({ queryKey: key('masters-dropdowns'), enabled: allowed, retry: false, queryFn: ({ signal }) => loadDropdowns(signal) });
  const groups = useQuery({ queryKey: key('accounting-list', 'vehicle-groups'), enabled: allowed, retry: false, queryFn: ({ signal }) => loadRows('/vehicle-groups', 'vehicle_groups', signal) });
  const names = (kind: 'partners' | 'vehicles') => (options.data?.[kind] ?? []).map((item) => ({ id: String(item.id), label: item.label }));
  const groupChoices = (groups.data ?? []).map((row) => ({ id: String(row.id), label: textOf(row, 'name') }));
  const target = (scheme: Row) => (textOf(scheme, 'target_type') === 'vehicle'
    ? names('vehicles').find((item) => item.id === String(scheme.vehicle_id))?.label
    : groupChoices.find((item) => item.id === String(scheme.vehicle_group_id))?.label) ?? '';
  return { allowed, manage, key, names, groupChoices, target };
}

function Problem({ error }: { error: unknown }) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  if (!error) return null;
  return <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{readClassified(error)?.message || t('rep.failed')}</AppText>;
}

export function SchemesScreen() {
  const { t } = useTranslation();
  const router = useRouter();
  const d = useDistribution();
  const [name, setName] = useState('');
  const [type, setType] = useState('vehicle');
  const [targetId, setTargetId] = useState('');
  const schemes = useQuery({ queryKey: d.key('distribution', 'schemes'), enabled: d.allowed, retry: false, queryFn: ({ signal }) => loadRows('/accounting/distribution-schemes', 'distribution_schemes', signal) });
  const open = (id: unknown) => router.push(`/(app)/accounts/distribution/${String(id)}` as '/(app)/accounts');
  const create = useMutation({
    mutationFn: async () => recordOf((await api.request<Row>({ method: 'POST', path: '/accounting/distribution-schemes', body: { name: name.trim(), target_type: type, [type === 'vehicle' ? 'vehicle_id' : 'vehicle_group_id']: Number(targetId) } })).data.distribution_scheme),
    onSuccess: (scheme) => {
      showSuccess(t('common.saved'));
      setName('');
      setTargetId('');
      void schemes.refetch();
      if (scheme) open(scheme.id);
    },
  });
  const header = { title: t('pt.schemes'), fallback: '/(app)/accounts' as const, icon: 'remuneration' as const };
  if (!d.allowed) return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  return (
    <AppScreen art="investments" scroll header={header}>
      <InfoNote text={t('accounts.distributionBlocked')} />
      {schemes.isLoading ? <SkeletonLoader rows={3} /> : null}
      {schemes.isError ? <ErrorState onRetry={() => { void schemes.refetch(); }} /> : null}
      {schemes.data?.length === 0 ? <AppText muted>{t('ledger.none')}</AppText> : null}
      {schemes.data && schemes.data.length > 0 ? (
        <ListGroup>
          {schemes.data.map((scheme) => <ListItem key={String(scheme.id)} icon="remuneration" title={textOf(scheme, 'name')} subtitle={[d.target(scheme), t(`pt.status.${textOf(scheme, 'status')}`)].filter(Boolean).join(' · ')} onPress={() => open(scheme.id)} />)}
        </ListGroup>
      ) : null}
      {d.manage ? (
        <AppCard style={{ gap: space.md }}>
          <AppText weight="semibold">{t('pt.newScheme')}</AppText>
          <AppInput required label={t('pt.schemeName')} value={name} onChangeText={setName} />
          <ChoiceChips value={type} onChange={(next) => { setType(next); setTargetId(''); }} options={[{ id: 'vehicle', label: t('accounts.vehicle') }, { id: 'vehicle_group', label: t('rep.col.group') }]} />
          <SelectInput required searchable label={t(type === 'vehicle' ? 'accounts.vehicle' : 'rep.col.group')} value={targetId} options={type === 'vehicle' ? d.names('vehicles') : d.groupChoices} onChange={setTargetId} />
          <Problem error={create.error} />
          <AppButton label={t('pt.newScheme')} loading={create.isPending} disabled={!name.trim() || !targetId || create.isPending} onPress={() => create.mutate()} />
        </AppCard>
      ) : null}
    </AppScreen>
  );
}

export function SchemeScreen({ id }: { id: string }) {
  const { t } = useTranslation();
  const router = useRouter();
  const locale = usePreferenceStore((state) => state.locale);
  const d = useDistribution();
  const [draft, setDraft] = useState<Stage[] | null>(null);
  const [from, setFrom] = useState('');
  const [to, setTo] = useState('');
  const [confirming, setConfirming] = useState(false);
  const [amount, setAmount] = useState('');
  const [label, setLabel] = useState('');
  const [shown, setShown] = useState<Row | null>(null);
  const [submit, startNew] = useOperationRequest();
  const scheme = useQuery({ queryKey: d.key('distribution', 'scheme', id), enabled: d.allowed, retry: false, queryFn: async ({ signal }) => recordOf((await loadObject(`/accounting/distribution-schemes/${id}`, signal)).distribution_scheme) });
  const runs = useQuery({ queryKey: d.key('distribution', 'runs', id), enabled: d.allowed, retry: false, queryFn: ({ signal }) => loadRows(`/accounting/distribution-runs?distribution_scheme_id=${id}`, 'distribution_runs', signal) });

  const versions = rowsOf(scheme.data?.versions).sort((a, b) => Number(b.version_number) - Number(a.version_number));
  const latest = versions[0];
  const isDraft = textOf(latest ?? {}, 'status') === 'draft';
  const saved: Stage[] = rowsOf(latest?.stages).map((stage) => ({
    name: textOf(stage, 'name'),
    basis: textOf(stage, 'calculation_basis'),
    method: textOf(stage, 'allocation_method'),
    members: rowsOf(stage.members).map((member) => ({ partnerId: String(member.partner_id), percent: trimPercent(textOf(member, 'percentage')) })),
  }));
  const stages = draft ?? (saved.length > 0 ? saved : [blankStage()]);
  const partners = d.names('partners');
  const partnerName = (partnerId: unknown) => partners.find((item) => item.id === String(partnerId))?.label ?? `#${String(partnerId)}`;
  const change = (at: number, next: Partial<Stage>) => setDraft(stages.map((stage, index) => (index === at ? { ...stage, ...next } : stage)));
  const reload = async () => { showSuccess(t('common.saved')); setDraft(null); await scheme.refetch(); };
  const write = useMutation({
    mutationFn: async (request: { method: 'POST' | 'PUT'; path: string; body: Row }) => api.request<Row>(request),
    onSuccess: reload,
  });
  const preview = useMutation({
    mutationFn: async () => recordOf((await submit({ method: 'POST', path: '/accounting/distribution-runs/calculate', body: { distribution_scheme_version_id: Number(latest?.id), input_distributable_amount: amount.trim(), ...(label.trim() ? { period_label: label.trim() } : {}) } }) as { data: Row }).data.distribution_run),
    onSuccess: (run) => {
      startNew();
      setShown(run);
      void runs.refetch();
    },
  });

  const header = { title: textOf(scheme.data ?? {}, 'name') || t('pt.schemes'), fallback: '/(app)/accounts/distribution' as '/(app)/accounts', icon: 'remuneration' as const, subtitle: scheme.data ? d.target(scheme.data) : undefined };
  if (!d.allowed) return <AppScreen header={header}><PermissionDeniedState onBack={() => router.back()} /></AppScreen>;
  // A failed read must leave the placeholder, with a way to try again.
  if (scheme.isError) return <AppScreen header={header}><ErrorState onRetry={() => { void scheme.refetch(); }} /></AppScreen>;
  if (!latest) return <AppScreen header={header}><SkeletonLoader variant="detail" /></AppScreen>;
  const range = (version: Row) => [textOf(version, 'effective_from'), textOf(version, 'effective_to')].map((date) => (date ? readableDate(date, locale) : '…')).join(' – ');
  const editing = d.manage && isDraft;
  return (
    <AppScreen scroll header={header}>
      <InfoNote text={t('pt.independent')} />
      <StatusBadge label={`${t('pt.version', { number: Number(latest.version_number) })} · ${t(`pt.status.${textOf(latest, 'status')}`)}`} tone={isDraft ? 'warning' : 'success'} />
      {textOf(latest, 'effective_from') ? <AppText muted>{range(latest)}</AppText> : null}
      {editing ? stages.map((stage, at) => (
        <AppCard key={at} style={{ gap: space.md }}>
          <AppInput required label={t('pt.stageName', { number: at + 1 })} value={stage.name} onChangeText={(name) => change(at, { name })} />
          <ChoiceChips group={t('rep.col.basis')} value={stage.basis} onChange={(basis) => change(at, { basis })} options={[{ id: 'original_result', label: t('pt.original_result') }, { id: 'remaining_result', label: t('pt.remaining_result') }]} />
          <ChoiceChips group={t('rep.col.method')} value={stage.method} onChange={(method) => change(at, { method })} options={[{ id: 'percentage', label: t('rep.code.percentage') }, { id: 'equal_split', label: t('rep.code.equal_split') }]} />
          {stage.members.map((member, index) => (
            <View key={index} style={{ gap: space.sm }}>
              <SelectInput required searchable label={`${t('accounts.partner')} ${at + 1}.${index + 1}`} value={member.partnerId} options={partners.filter((item) => item.id === member.partnerId || !stage.members.some((other) => other.partnerId === item.id))} onChange={(partnerId) => change(at, { members: stage.members.map((other, i) => (i === index ? { ...other, partnerId } : other)) })} />
              {stage.method === 'percentage' ? <AppInput required label={`${t('rep.col.percentage')} ${at + 1}.${index + 1}`} value={member.percent} keyboardType="decimal-pad" onChangeText={(percent) => change(at, { members: stage.members.map((other, i) => (i === index ? { ...other, percent } : other)) })} /> : null}
              {stage.members.length > 1 ? <AppButton label={`${t('pt.removePartner')} ${at + 1}.${index + 1}`} variant="ghost" onPress={() => change(at, { members: stage.members.filter((_, i) => i !== index) })} /> : null}
            </View>
          ))}
          <AppButton label={t('masters.addPartner')} variant="secondary" onPress={() => change(at, { members: [...stage.members, { partnerId: '', percent: '' }] })} />
          {stages.length > 1 ? <AppButton label={t('pt.removeStage', { number: at + 1 })} variant="ghost" onPress={() => setDraft(stages.filter((_, i) => i !== at))} /> : null}
        </AppCard>
      )) : saved.map((stage, at) => (
        <AppCard key={at} style={{ gap: space.sm }}>
          <AppText weight="semibold">{stage.name}</AppText>
          <AppText variant="caption" muted>{t(`pt.${stage.basis}`)}</AppText>
          <FactRows facts={stage.members.map((member) => ({ label: partnerName(member.partnerId), value: stage.method === 'percentage' ? `${member.percent}%` : t('rep.code.equal_split') }))} />
        </AppCard>
      ))}
      <Problem error={write.error} />
      {editing ? (
        <>
          <AppButton label={t('pt.addStage')} variant="secondary" onPress={() => setDraft([...stages, blankStage()])} />
          <AppButton label={t('pt.saveStages')} loading={write.isPending} disabled={draft === null || !stagesComplete(stages) || write.isPending} onPress={() => write.mutate({ method: 'PUT', path: `/accounting/distribution-scheme-versions/${String(latest.id)}/stages`, body: { stages: stagesPayload(stages) } })} />
          <AppCard style={{ gap: space.md }}>
            <DateField required label={t('rep.col.effective_from')} value={from} onChange={setFrom} />
            <DateField label={t('rep.col.effective_to')} value={to} onChange={setTo} />
            <AppButton label={t('pt.activate')} variant="secondary" disabled={!from || draft !== null || saved.length === 0 || write.isPending} onPress={() => setConfirming(true)} />
          </AppCard>
        </>
      ) : d.manage ? (
        <AppButton label={t('pt.newVersion')} variant="secondary" loading={write.isPending} onPress={() => write.mutate({ method: 'POST', path: `/accounting/distribution-schemes/${id}/versions`, body: {} })} />
      ) : null}
      {versions.length > 1 ? (
        <>
          <SectionHeader title={t('pt.versions')} />
          <AppCard><FactRows facts={versions.slice(1).map((version) => ({ label: `${t('pt.version', { number: Number(version.version_number) })} · ${t(`pt.status.${textOf(version, 'status')}`)}`, value: textOf(version, 'effective_from') ? range(version) : '' }))} /></AppCard>
        </>
      ) : null}
      {d.manage && saved.length > 0 && draft === null ? (
        <>
          <SectionHeader title={t('pt.preview')} />
          <AppCard style={{ gap: space.md }}>
            <AppText variant="caption" muted>{t('pt.previewNote')}</AppText>
            <AppInput required label={t('rep.col.input_amount')} value={amount} onChangeText={setAmount} keyboardType="numbers-and-punctuation" />
            <AppInput label={t('pt.periodLabel')} value={label} onChangeText={setLabel} />
            <Problem error={preview.error} />
            <AppButton label={t('pt.calculate')} loading={preview.isPending} disabled={!/^-?\d+(\.\d{1,2})?$/.test(amount.trim()) || preview.isPending} onPress={() => preview.mutate()} />
          </AppCard>
        </>
      ) : null}
      {shown ? (
        <>
          <StatusBadge label={t('pt.notPosted')} tone="warning" />
          <AppCard>
            <FactRows facts={[
              { label: t('rep.col.input_amount'), value: formatInr(textOf(shown, 'input_distributable_amount')) },
              { label: t('pt.allocated'), value: formatInr(textOf(shown, 'allocated_total_amount')) },
              { label: t('pt.rounding'), value: formatInr(textOf(shown, 'rounding_adjustment_amount')) },
              ...rowsOf(shown.beneficiary_totals).map((total) => ({ label: partnerName(total.partner_id), value: formatInr(textOf(total, 'total_amount')) })),
            ]} />
          </AppCard>
          {rowsOf(shown.items).map((item, index) => (
            <AppCard key={index} style={{ gap: space.xs }}>
              <AppText weight="semibold">{`${textOf(item, 'stage_name')} · ${partnerName(item.partner_id)}`}</AppText>
              <FactRows facts={[
                { label: t('rep.col.basis'), value: formatInr(textOf(item, 'basis_amount')) },
                { label: t('rep.col.percentage'), value: textOf(item, 'percentage') ? `${trimPercent(textOf(item, 'percentage'))}%` : t('rep.code.equal_split') },
                { label: t('ops.amount'), value: formatInr(textOf(item, 'amount')) },
              ]} />
            </AppCard>
          ))}
          <ExportButtons type="distribution_run" id={Number(shown.id)} from="" to="" />
        </>
      ) : null}
      {runs.data && runs.data.length > 0 ? (
        <>
          <SectionHeader title={t('pt.savedPreviews')} />
          <ListGroup>
            {runs.data.map((run) => <ListItem key={String(run.id)} icon="reports" title={textOf(run, 'period_label') || readableDate(textOf(run, 'calculated_at').slice(0, 10), locale)} subtitle={formatInr(textOf(run, 'input_distributable_amount'))} onPress={() => setShown(run)} />)}
          </ListGroup>
        </>
      ) : null}
      <ConfirmationDialog
        visible={confirming}
        title={t('pt.activate')}
        body={t('pt.activateNote', { from: from ? readableDate(from, locale) : '' })}
        confirmLabel={t('pt.activate')}
        cancelLabel={t('common.cancel')}
        onCancel={() => setConfirming(false)}
        onConfirm={() => {
          setConfirming(false);
          write.mutate({ method: 'POST', path: `/accounting/distribution-scheme-versions/${String(latest.id)}/activate`, body: { effective_from: from, ...(to ? { effective_to: to } : {}) } });
        }}
      />
    </AppScreen>
  );
}
