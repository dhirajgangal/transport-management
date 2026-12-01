import { useEffect, useState } from 'react';
import { Pressable } from 'react-native';
import { useTranslation } from 'react-i18next';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { api } from '@/api/runtime';
import type { ClassifiedError } from '@/api/errors';
import { AppButton } from '@/components/AppButton';
import { AppInput } from '@/components/AppInput';
import { AppText } from '@/components/AppText';
import { BottomSheet } from '@/components/BottomSheet';
import { DateField } from '@/components/DateField';
import { ErrorState } from '@/components/ErrorState';
import { FilterBar } from '@/components/FilterBar';
import { InfoNote } from '@/components/InfoNote';
import { ListGroup, ListItem } from '@/components/ListItem';
import { PasswordInput } from '@/components/PasswordInput';
import { SelectInput } from '@/components/SelectInput';
import { SkeletonLoader } from '@/components/SkeletonLoader';
import { showSuccess } from '@/components/Toast';
import { documentForm, pickPrivateDocument, sharePrivateAttachment, type PickedDocument } from '@/features/documents/privateFile';
import { activeSharesValid, asRecord, masterMutationBlocked, stripDriverRestricted } from '@/features/masters/contract';
import { loadDropdowns, type NamedOption } from '@/features/masters/masterApi';
import { readableDate } from '@/features/masters/presentation';
import { valueLabel } from '@/features/shared/labels';
import { useSendOnce } from '@/features/shared/useSendOnce';
import { tenantKey } from '@/session/identityBoundary';
import { useTenantScope } from '@/session/useTenantScope';
import { useConnectivityStore } from '@/stores/connectivityStore';
import { usePreferenceStore } from '@/stores/preferenceStore';
import { useTheme } from '@/theme/ThemeProvider';
import { touchTarget } from '@/theme/tokens';
import { formatInr } from '@/utils/money';

/*
 * The record sections of a vehicle, driver or pump, each in its own sheet. A panel stays mounted
 * while its sheet is closed, so typed input survives closing it; `onDraft` tells the screen to ask
 * before leaving. Nothing is sent except by the named button in the sheet.
 */

type SheetProps = { visible: boolean; onClose: () => void };
type DraftProps<K extends string> = SheetProps & { onDraft: (key: K, dirty: boolean) => void };

function useDraftReport<K extends string>(key: K, dirty: boolean, onDraft: (key: K, dirty: boolean) => void): void {
  useEffect(() => {
    onDraft(key, dirty);
  }, [dirty, key, onDraft]);
}

/** One offline check and one double-tap lock for every send in a sheet. */
function useSheetSend() {
  const { t } = useTranslation();
  const online = useConnectivityStore((state) => state.online);
  const [notice, setNotice] = useState('');
  const sendOnce = useSendOnce();
  const send = (start: (done: () => void) => void) => {
    if (masterMutationBlocked(online)) {
      setNotice(t('masters.offline'));
      return;
    }
    setNotice('');
    sendOnce(start);
  };
  return { notice, setNotice, send };
}

function Problem({ text }: { text: string | undefined }) {
  const { colors } = useTheme();
  return text ? <AppText accessibilityLiveRegion="polite" style={{ color: colors.error }}>{text}</AppText> : null;
}

/** A text action at the end of a row. A full button would collapse there. */
function RowAction({ label, onPress }: { label: string; onPress: () => void }) {
  const { colors } = useTheme();
  return (
    <Pressable accessibilityRole="button" onPress={onPress} style={{ minHeight: touchTarget, minWidth: touchTarget, justifyContent: 'center', alignItems: 'flex-end' }}>
      <AppText variant="label" numberOfLines={1} style={{ color: colors.primaryText }}>{label}</AppText>
    </Pressable>
  );
}

function message(error: unknown): string | undefined {
  return error ? (error as ClassifiedError).message : undefined;
}

function toOptions(rows: NamedOption[] | undefined) {
  return (rows ?? []).map((item) => ({ id: String(item.id), label: item.label }));
}

function nestedName(row: Record<string, unknown>, key: string): string {
  const value = asRecord(row[key]);
  const name = value?.name ?? value?.registration_number;
  return typeof name === 'string' ? name : '';
}

function useDropdowns(enabled: boolean) {
  const { userId, companyId, authenticated } = useTenantScope();
  return useQuery({
    queryKey: tenantKey({ userId, companyId }, 'masters-dropdowns'),
    enabled: authenticated && enabled,
    queryFn: ({ signal }) => loadDropdowns(signal),
    retry: false,
  });
}

export function AssignmentPanel({ vehicleId, manage, visible, onClose, onDraft }: DraftProps<'assignment'> & { vehicleId: number; manage: boolean }) {
  const { t } = useTranslation();
  const locale = usePreferenceStore((state) => state.locale);
  const client = useQueryClient();
  const { userId, companyId, authenticated } = useTenantScope();
  const [driverId, setDriverId] = useState('');
  const [ending, setEnding] = useState(false);
  const { notice, send } = useSheetSend();
  useDraftReport('assignment', driverId !== '', onDraft);
  const history = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'vehicle-assignments', vehicleId),
    enabled: authenticated && visible,
    queryFn: async ({ signal }) => {
      const response = await api.request<{ assignments: Record<string, unknown>[] }>({ method: 'GET', path: `/vehicles/${vehicleId}/assignments`, signal });
      return response.data.assignments ?? [];
    },
    retry: false,
  });
  const dropdowns = useDropdowns(manage && visible);
  const refresh = async () => {
    await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'vehicle-assignments', vehicleId) });
    await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'master', 'vehicles', vehicleId) });
  };
  const assign = useMutation({
    mutationFn: () => api.request({ method: 'POST', path: `/vehicles/${vehicleId}/assign-driver`, body: { driver_id: Number(driverId) } }),
    onSuccess: async () => {
      setDriverId('');
      showSuccess(t('common.saved'));
      onClose();
      await refresh();
    },
  });
  const unassign = useMutation({
    mutationFn: () => api.request({ method: 'POST', path: `/vehicles/${vehicleId}/unassign-driver` }),
    onSuccess: async () => {
      setEnding(false);
      showSuccess(t('common.saved'));
      onClose();
      await refresh();
    },
  });
  const close = () => {
    setEnding(false);
    onClose();
  };
  const rows = history.data ?? [];
  const footer = !manage ? undefined : ending ? (
    <>
      <Problem text={notice || message(unassign.error)} />
      <AppText>{t('masters.confirmUnassign')}</AppText>
      <AppButton label={t('masters.unassign')} variant="danger" loading={unassign.isPending} onPress={() => send((done) => unassign.mutate(undefined, { onSettled: done }))} />
      <AppButton label={t('common.cancel')} variant="secondary" onPress={() => setEnding(false)} />
    </>
  ) : (
    <>
      <Problem text={notice || message(assign.error)} />
      <AppButton label={t('masters.assign')} loading={assign.isPending} disabled={driverId === ''} onPress={() => send((done) => assign.mutate(undefined, { onSettled: done }))} />
      <AppButton label={t('masters.unassign')} variant="dangerSoft" onPress={() => setEnding(true)} />
    </>
  );
  return (
    <BottomSheet visible={visible} title={t('masters.driverHistory')} onClose={close} footer={footer}>
      {manage && !ending ? <SelectInput label={t('masters.assign')} value={driverId} onChange={setDriverId} options={toOptions(dropdowns.data?.drivers)} /> : null}
      {history.isLoading ? <SkeletonLoader rows={2} /> : null}
      {history.isError ? <ErrorState onRetry={() => { void history.refetch(); }} /> : null}
      {history.isSuccess && rows.length === 0 ? <AppText muted>{t('masters.noHistory')}</AppText> : null}
      {rows.length > 0 ? (
        <ListGroup>
          {rows.map((item) => (
            <ListItem
              key={String(item.id)}
              icon="driver"
              title={nestedName(item, 'driver') || t('masters.notLoaded')}
              subtitle={[item.assigned_from, item.assigned_to].filter((value): value is string => typeof value === 'string' && value !== '').map((value) => readableDate(value, locale)).join(' → ') || undefined}
            />
          ))}
        </ListGroup>
      ) : null}
    </BottomSheet>
  );
}

export function DocumentsPanel({ path, manage, kinds, visible, onClose, onDraft }: DraftProps<'documents'> & { path: string; manage: boolean; kinds: string[] }) {
  const { t } = useTranslation();
  const locale = usePreferenceStore((state) => state.locale);
  const client = useQueryClient();
  const first = kinds[0] ?? 'other';
  const [kind, setKind] = useState(first);
  const [expires, setExpires] = useState('');
  const [file, setFile] = useState<PickedDocument | null>(null);
  const { notice, setNotice, send } = useSheetSend();
  const { userId, companyId, authenticated } = useTenantScope();
  useDraftReport('documents', file !== null || expires !== '', onDraft);
  const documents = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'documents', path),
    enabled: authenticated && visible,
    queryFn: async ({ signal }) => {
      const response = await api.request<{ documents: Record<string, unknown>[] }>({ method: 'GET', path, signal });
      return response.data.documents ?? [];
    },
    retry: false,
  });
  const upload = useMutation({
    mutationFn: () => {
      if (!file) {
        throw new Error('file');
      }
      return api.request({ method: 'POST', path, formData: documentForm(file, { document_type: kind, expires_on: expires }) });
    },
    onSuccess: async () => {
      setFile(null);
      setExpires('');
      showSuccess(t('common.saved'));
      onClose();
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'documents', path) });
    },
  });
  const rows = documents.data ?? [];
  return (
    <BottomSheet
      visible={visible}
      title={t('masters.documents')}
      onClose={onClose}
      footer={manage ? (
        <>
          <Problem text={notice || message(upload.error)} />
          <AppButton label={t('masters.upload')} loading={upload.isPending} onPress={() => {
            if (!file) {
              setNotice(t('masters.noFile'));
              return;
            }
            send((done) => upload.mutate(undefined, { onSettled: done }));
          }} />
        </>
      ) : notice ? <Problem text={notice} /> : undefined}
    >
      {documents.isLoading ? <SkeletonLoader rows={2} /> : null}
      {documents.isError ? <ErrorState onRetry={() => { void documents.refetch(); }} /> : null}
      {documents.isSuccess && rows.length === 0 ? <AppText muted>{t('masters.noDocuments')}</AppText> : null}
      {rows.length > 0 ? (
        <ListGroup>
          {rows.map((item) => (
            <ListItem
              key={String(item.id)}
              icon="document"
              title={valueLabel(t, String(item.document_type ?? ''))}
              subtitle={typeof item.expires_on === 'string' ? `${t('masters.expires')}: ${readableDate(item.expires_on, locale)}` : undefined}
              right={typeof item.attachment_id === 'number' ? (
                <RowAction label={t('masters.download')} onPress={() => { void sharePrivateAttachment(item.attachment_id as number).catch(() => setNotice(t('error.body'))); }} />
              ) : undefined}
            />
          ))}
        </ListGroup>
      ) : null}
      {manage ? (
        <>
          <InfoNote text={t('masters.fileTypes')} />
          <SelectInput label={t('masters.documentType')} value={kind} onChange={setKind} clearable={false} options={kinds.map((item) => ({ id: item, label: valueLabel(t, item) }))} />
          <DateField label={t('masters.expires')} value={expires} onChange={setExpires} />
          <AppButton label={file ? file.name : t('masters.chooseFile')} icon="document" variant="secondary" onPress={() => { void pickPrivateDocument().then((picked) => setFile(picked)); }} />
        </>
      ) : null}
    </BottomSheet>
  );
}

export function CompensationRatesPanel({ driverId, enabled, visible, onClose }: SheetProps & { driverId: number; enabled: boolean }) {
  const { t } = useTranslation();
  const locale = usePreferenceStore((state) => state.locale);
  const { userId, companyId, authenticated } = useTenantScope();
  const rates = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'driver-rates', driverId),
    enabled: authenticated && enabled && visible,
    queryFn: async ({ signal }) => api.request<Record<string, unknown>>({ method: 'GET', path: `/driver-compensation/rates?driver_id=${driverId}`, signal }),
    retry: false,
  });
  const suggestions = asRecord(rates.data?.data.suggested_seed_defaults);
  const rows = Array.isArray(rates.data?.data.compensation_rates)
    ? rates.data.data.compensation_rates.flatMap((item) => {
        const rate = asRecord(item);
        return rate ? [rate] : [];
      })
    : [];
  const forbidden = rates.isError && (rates.error as unknown as ClassifiedError).kind === 'forbidden';
  return (
    <BottomSheet visible={visible} title={t('masters.rates')} onClose={onClose}>
      <InfoNote text={t('masters.compensationNote')} />
      {rates.isLoading ? <SkeletonLoader rows={2} /> : null}
      {forbidden ? <AppText muted>{t('denied.body')}</AppText> : null}
      {rates.isError && !forbidden ? <ErrorState onRetry={() => { void rates.refetch(); }} /> : null}
      {typeof suggestions?.salaried_daily_allowance === 'string' ? <AppText>{t('masters.suggestedAllowance')}: {formatInr(suggestions.salaried_daily_allowance)}</AppText> : null}
      {typeof suggestions?.daily_rate_wage === 'string' ? <AppText>{t('masters.suggestedWage')}: {formatInr(suggestions.daily_rate_wage)}</AppText> : null}
      {rows.length > 0 ? (
        <ListGroup>
          {rows.map((rate) => (
            <ListItem
              key={String(rate.id)}
              icon="wallet"
              title={valueLabel(t, String(rate.compensation_type ?? ''))}
              subtitle={typeof rate.effective_from === 'string' ? readableDate(rate.effective_from, locale) : undefined}
              right={<AppText weight="semibold" tabular>{rate.is_company_default ? t('masters.companyDefault') : formatInr(typeof rate.daily_allowance_amount === 'string' ? rate.daily_allowance_amount : typeof rate.daily_wage_amount === 'string' ? rate.daily_wage_amount : null)}</AppText>}
            />
          ))}
        </ListGroup>
      ) : null}
    </BottomSheet>
  );
}

export function DriverLoginPanel({ driverId, visible, onClose, onDraft }: DraftProps<'login'> & { driverId: number }) {
  const { t } = useTranslation();
  const client = useQueryClient();
  const { userId, companyId } = useTenantScope();
  const [password, setPassword] = useState('');
  const [email, setEmail] = useState('');
  const { notice, send } = useSheetSend();
  useDraftReport('login', password !== '' || email !== '', onDraft);
  const login = useMutation({
    mutationFn: () => api.request({ method: 'POST', path: `/drivers/${driverId}/create-login`, body: { password, email: email.trim() === '' ? undefined : email.trim() } }),
    onSuccess: async () => {
      setPassword('');
      setEmail('');
      showSuccess(t('common.saved'));
      onClose();
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'master', 'drivers', driverId) });
    },
  });
  return (
    <BottomSheet
      visible={visible}
      title={t('masters.createLogin')}
      onClose={onClose}
      footer={
        <>
          <Problem text={notice || message(login.error)} />
          <AppButton label={t('masters.createLogin')} loading={login.isPending} disabled={password.length < 8} onPress={() => send((done) => login.mutate(undefined, { onSettled: done }))} />
        </>
      }
    >
      <PasswordInput label={t('masters.password')} value={password} onChangeText={setPassword} />
      <AppInput label={t('masters.email')} value={email} onChangeText={setEmail} keyboardType="email-address" autoCapitalize="none" autoCorrect={false} />
    </BottomSheet>
  );
}

export function PumpRatesPanel({ pumpId, manage, visible, onClose, onDraft }: DraftProps<'pump-rates'> & { pumpId: number; manage: boolean }) {
  const { t } = useTranslation();
  const locale = usePreferenceStore((state) => state.locale);
  const client = useQueryClient();
  const [rate, setRate] = useState('');
  const [effective, setEffective] = useState('');
  const { userId, companyId, authenticated } = useTenantScope();
  const { notice, send } = useSheetSend();
  useDraftReport('pump-rates', rate !== '' || effective !== '', onDraft);
  const rates = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'pump-rates', pumpId),
    enabled: authenticated && visible,
    queryFn: async ({ signal }) => {
      const response = await api.request<{ rates: Record<string, unknown>[] }>({ method: 'GET', path: `/fuel-pumps/${pumpId}/rates`, signal });
      return response.data.rates ?? [];
    },
    retry: false,
  });
  const add = useMutation({
    mutationFn: () => api.request({ method: 'POST', path: `/fuel-pumps/${pumpId}/rates`, body: { rate_per_litre: rate.trim(), effective_at: effective.trim() } }),
    onSuccess: async () => {
      setRate('');
      setEffective('');
      showSuccess(t('common.saved'));
      onClose();
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'pump-rates', pumpId) });
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'master', 'fuel-pumps', pumpId) });
    },
  });
  const rows = rates.data ?? [];
  return (
    <BottomSheet
      visible={visible}
      title={t('masters.rateHistory')}
      onClose={onClose}
      footer={manage ? (
        <>
          <Problem text={notice || message(add.error)} />
          <AppButton label={t('masters.addRate')} loading={add.isPending} onPress={() => send((done) => add.mutate(undefined, { onSettled: done }))} />
        </>
      ) : undefined}
    >
      {manage ? (
        <>
          <AppInput label={t('masters.rate')} value={rate} onChangeText={setRate} keyboardType="decimal-pad" />
          {/* Typed, because the server also accepts a time of day here. */}
          <AppInput label={t('masters.effective')} value={effective} onChangeText={setEffective} placeholder={t('masters.dateHint')} autoCapitalize="none" />
        </>
      ) : null}
      {rates.isLoading ? <SkeletonLoader rows={2} /> : null}
      {rates.isError ? <ErrorState onRetry={() => { void rates.refetch(); }} /> : null}
      {rows.length > 0 ? (
        <ListGroup>
          {rows.map((item) => (
            <ListItem
              key={String(item.id)}
              icon="fuel-pump"
              title={formatInr(typeof item.rate_per_litre === 'string' ? item.rate_per_litre : null)}
              subtitle={typeof item.effective_at === 'string' ? readableDate(item.effective_at, locale) : undefined}
            />
          ))}
        </ListGroup>
      ) : null}
    </BottomSheet>
  );
}

export function PartnershipPanel({ vehicleId, manage, visible, onClose, onDraft }: DraftProps<'partnership'> & { vehicleId: number; manage: boolean }) {
  const { t } = useTranslation();
  const { colors } = useTheme();
  const client = useQueryClient();
  const [shareType, setShareType] = useState('profit');
  const [status, setStatus] = useState('active');
  const [effective, setEffective] = useState('');
  const [partnerId, setPartnerId] = useState('');
  const [percent, setPercent] = useState('');
  const [partnerId2, setPartnerId2] = useState('');
  const [percent2, setPercent2] = useState('');
  const { userId, companyId, authenticated } = useTenantScope();
  const { notice, send } = useSheetSend();
  useDraftReport('partnership', [effective, partnerId, percent, partnerId2, percent2].some((value) => value !== ''), onDraft);
  const history = useQuery({
    queryKey: tenantKey({ userId, companyId }, 'vehicle-partnerships', vehicleId),
    enabled: authenticated && visible,
    queryFn: async ({ signal }) => {
      const response = await api.request<{ vehicle_partners: Record<string, unknown>[] }>({ method: 'GET', path: `/vehicles/${vehicleId}/partnerships`, signal });
      return (response.data.vehicle_partners ?? []).map((row) => stripDriverRestricted(row, 'owner'));
    },
    retry: false,
  });
  const dropdowns = useDropdowns(manage && visible);
  const second = percent2.trim() !== '';
  const percents = second ? [percent, percent2] : [percent];
  const shares = [
    { partner_id: Number(partnerId), share_percent: percent.trim(), share_type: shareType },
    ...(second ? [{ partner_id: Number(partnerId2), share_percent: percent2.trim(), share_type: shareType }] : []),
  ];
  const save = useMutation({
    mutationFn: () => api.request({
      method: 'POST',
      path: `/vehicles/${vehicleId}/partnerships`,
      body: {
        effective_from: effective.trim(),
        status,
        shares,
      },
    }),
    onSuccess: async () => {
      setEffective('');
      setPartnerId('');
      setPercent('');
      setPartnerId2('');
      setPercent2('');
      showSuccess(t('common.saved'));
      onClose();
      await client.invalidateQueries({ queryKey: tenantKey({ userId, companyId }, 'vehicle-partnerships', vehicleId) });
    },
  });
  const valid = partnerId !== '' && effective.trim() !== '' && (!second || partnerId2 !== '') && activeSharesValid(percents, status);
  const partners = toOptions(dropdowns.data?.partners);
  const rows = history.data ?? [];
  return (
    <BottomSheet
      visible={visible}
      title={t('masters.partnershipRow')}
      onClose={onClose}
      footer={manage ? (
        <>
          <Problem text={notice || message(save.error)} />
          <AppButton label={t('masters.save')} loading={save.isPending} disabled={!valid} onPress={() => send((done) => save.mutate(undefined, { onSettled: done }))} />
        </>
      ) : undefined}
    >
      <InfoNote text={t('masters.partnershipHelp')} />
      <InfoNote text={t('masters.capitalNote')} />
      {history.isLoading ? <SkeletonLoader rows={2} /> : null}
      {history.isError ? <ErrorState onRetry={() => { void history.refetch(); }} /> : null}
      {rows.length > 0 ? (
        <ListGroup>
          {rows.map((item) => (
            <ListItem
              key={String(item.id)}
              icon="partner"
              title={nestedName(item, 'partner') || t('masters.notLoaded')}
              subtitle={valueLabel(t, String(item.share_type ?? '')) || undefined}
              right={typeof item.share_percent === 'string' ? <AppText weight="semibold" tabular>{item.share_percent}%</AppText> : undefined}
            />
          ))}
        </ListGroup>
      ) : null}
      {manage ? (
        <>
          <FilterBar value={shareType} onChange={setShareType} options={[{ id: 'profit', label: t('masters.profitShare') }, { id: 'ownership', label: t('masters.ownershipShare') }]} />
          <FilterBar value={status} onChange={setStatus} options={[{ id: 'active', label: t('masters.active') }, { id: 'draft', label: t('masters.draft') }, { id: 'ended', label: t('masters.ended') }]} />
          <SelectInput label={t('masters.partnerOne')} value={partnerId} onChange={setPartnerId} options={partners} />
          <AppInput label={t('masters.share')} value={percent} onChangeText={setPercent} keyboardType="decimal-pad" />
          <SelectInput label={t('masters.partnerTwo')} value={partnerId2} onChange={setPartnerId2} options={partners} />
          <AppInput label={t('masters.share')} value={percent2} onChangeText={setPercent2} keyboardType="decimal-pad" />
          <DateField label={t('masters.effective')} value={effective} onChange={setEffective} />
          {!valid && percent.trim() !== '' ? <AppText style={{ color: colors.error }}>{t('masters.partnershipHelp')}</AppText> : null}
        </>
      ) : null}
    </BottomSheet>
  );
}
